<?php

namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Enums\IssueCategory;
use App\Enums\IssueProduct;
use App\Enums\IssueStatus;
use App\Http\Controllers\TicketController;
use App\Models\Ticket;
use App\Support\Linker\LinkerResponse;
use Illuminate\Support\Facades\Auth;

/**
 * 工單 —— 使用者端，含兩個版本的開單精靈。
 *
 * | | 伺服器版 `next()` / `submit()` | 本地版 `quickSubmit()` |
 * |---|---|---|
 * | 步驟切換 | 每一步往返一次 | 純客戶端，不發請求 |
 * | 草稿在哪 | 伺服器（前端看不到也改不到） | 客戶端狀態（重新整理就沒了） |
 * | 流程守衛 | 跳步一定 conflict | 沒有 —— 伺服器不知道走到第幾步 |
 * | 資料驗證 | 每一步一次 + 送出再一次 | 送出時一次 |
 * | 錯誤時機 | 當下那一步 | 全部集中在最後 |
 * | 請求數 | 3 | 1 |
 *
 * 選哪個：欄位少、驗證便宜、沒有步驟間相依 → 本地版；
 * 步驟之間有相依（第 2 步的選項取決於第 1 步）、或流程本身就是規則
 * （審核、付款）→ 伺服器版。
 *
 * 這個精靈本身**三步都只做格式驗證**，所以照 docs/Linker/decision-wizard-state.md
 * 的判準，正解是本地版；伺服器版留著是對照組。要接 linker 的判準不是
 * 「這是不是一個步驟」，而是「這一步要問的問題，前端答得出來嗎」——
 * 唯一性、額度、擁有權、下一步的選項才值得一趟往返。
 *
 * 另外：伺服器版的 maxStep / draft 撐不過重新整理（實例 uuid 隨 DOM 一起丟掉，
 * 下次渲染是全新的實例）。要續填請寫資料庫草稿列，不要調長 TTL。
 *
 * 精靈是這套架構最划算的地方：**進度與草稿都在伺服器**。前端只有一個
 * 不透明的 instance id，看不到也改不到 draft，改屬性跳步也沒有用。
 * 不需要簽章、不需要 hydrate/dehydrate，整類竄改攻擊不存在。
 *
 * 兩邊各記各的，而且刻意不一樣：
 *
 *   前端記 step    —— 現在在看第幾張卡片。純顯示，改它只是換一張卡片
 *   伺服器記 maxStep —— 已經驗過、可以往前的最遠一步。這個才是門檻
 *   伺服器記 draft  —— 每一步驗過的值。送出時只認它，前端送什麼都不看
 *
 * 因為門檻是 maxStep 而不是「前端說的 step」，往回看再往前走完全正常，
 * 而跳過中間某一步一定是 conflict。
 *
 * 分工守得很緊：
 *   - 「往前一步」要驗那一步的欄位 → 走這裡（真的需要伺服器）
 *   - 「按回去看第 1 步」是純顯示 → data-state-set，一個請求都不發
 *   - 「確認頁把選了什麼列出來」也是純顯示 → data-state-is / data-state-text
 *   - 要換一整塊 HTML → 回一個 render.fragment 交給 renderBlade
 *
 * 這一支不回 HTML、不碰 DOM。
 */
class TicketLinker extends LinkerComponent
{
    public static string $alias = 'ticket';

    /** 精靈總步數。最後一步是確認頁，沒有自己的欄位 */
    public const STEPS = 3;

    /*
     * 客戶端命名空間與視窗 key。
     *
     * 這幾個字串同時出現在模板（@renderObject / @modal）與這裡的 pipeline
     * （state.clear / state.set）。兩邊各寫一次的話，改名時會有一邊沒改到，
     * 症狀是「送出成功但視窗沒關」或「草稿沒清乾淨」—— 都不會報錯。
     * 模板也 import 這個類別取用這些常數。
     */
    public const LIST_SCOPE = 'ticketList';

    /** 伺服器版精靈：每一步都往返一次 */
    public const SCOPE = 'ticketWizard';

    public const MODAL = 'newTicket';

    /** 本地版精靈：送出前一個請求都不發 */
    public const QUICK_SCOPE = 'ticketQuickWizard';

    public const QUICK_MODAL = 'quickTicket';

    /**
     * 掛載點：partials/ticket/list.blade.php（ticket.index）、
     * partials/ticket/page.blade.php 與 pages/ticket/view.blade.php（ticket.view）。
     *
     * 兩個開單精靈都活在 ticket.index 的彈出視窗裡，不是獨立頁面，
     * 所以不需要額外列。
     */
    public function allowsRefererUrls(): array
    {
        return ['ticket.*'];
    }

    public function mount(array $params = []): void
    {
        $this->resetWizard();

        $this->set('filters', ['keyword' => '', 'status' => '', 'product' => '']);
    }

    /* 查詢 -------------------------------------------------------------- */

    #[Computable]
    #[Validate([
        'keyword' => 'nullable|string|max:64',
        'status' => 'nullable|string',
        'product' => 'nullable|string',
    ])]
    public function filter(array $args): LinkerResponse
    {
        $filters = [
            'keyword' => trim($args['keyword'] ?? ''),
            // 查詢用的 enum 值不合法就當「沒篩選」，不要丟錯
            'status' => IssueStatus::tryFrom($args['status'] ?? '') !== null ? $args['status'] : '',
            'product' => IssueProduct::tryFrom($args['product'] ?? '') !== null ? $args['product'] : '',
        ];

        $this->set('filters', $filters);

        return $this->ok(['matchCount' => $this->query($filters)->count()])
            ->call('render.fragment', [
                'target' => '#ticket-list-results',
                'name' => TicketController::class,
                'params' => ['mode' => 'results'] + $filters,
            ]);
    }

    /* 精靈 -------------------------------------------------------------- */

    /**
     * 往前一步。
     *
     * 收的欄位是全部步驟的聯集（#[Validate] 是靜態的，一支方法只能有一組），
     * 真正的規則按步驟在 stepErrors() 裡挑 —— 這樣「第 2 步不填主旨就過不去」
     * 這件事才在伺服器，而不是靠前端的 required 屬性。
     */
    #[Computable]
    #[Validate([
        'step' => 'required|integer|min:1|max:'.self::STEPS,
        'product' => 'nullable|string',
        'category' => 'nullable|string',
        'enable' => 'nullable',
        'title' => 'nullable|string',
        'description' => 'nullable|string',
    ])]
    public function next(array $args): LinkerResponse
    {
        $step = (int) $args['step'];
        $reached = (int) $this->get('maxStep', 1);

        /*
         * 只能送「已經解鎖過」的那幾步。
         *
         * 往回改再往前走是正常的（step < maxStep），跳過中間某一步不是
         * （step > maxStep）。後者只有兩種可能：有人改屬性想跳步，或同一個
         * 實例被兩個分頁同時操作 —— 兩種都回 conflict，draft 一個字都不動。
         */
        if ($step < 1 || $step > $reached) {
            return LinkerResponse::conflict();
        }

        $errors = $this->stepErrors($step, $args);

        if ($errors !== []) {
            return LinkerResponse::validation($errors);
        }

        // 同一步再走一次就是覆蓋 —— 回頭改過的值要蓋掉舊的，否則送出時
        // 存進去的會是使用者早就改掉的那一份
        $this->set('draft', array_merge($this->get('draft', []), $this->stepValues($step, $args)));

        $next = min($step + 1, self::STEPS);

        $this->set('maxStep', max($reached, $next));

        return $this->ok([
            'step' => $next,
            'maxStep' => (int) $this->get('maxStep'),
        ]);
    }

    /**
     * 送出。
     *
     * 不收任何參數 —— 要存的東西早就在伺服器的 draft 裡了。前端能做的
     * 只有「按下去」，沒有可以竄改的欄位。
     */
    #[Computable]
    public function submit(array $args): LinkerResponse
    {
        // 沒解鎖到最後一步就是有人跳過了中間的驗證
        if ((int) $this->get('maxStep', 1) < self::STEPS) {
            return LinkerResponse::conflict();
        }

        $draft = $this->get('draft', []);

        /*
         * 每一步再驗一次。
         *
         * 看起來重複，但 next() 驗的是「當下送來的那幾個欄位」，這裡驗的是
         * 「最後要寫進資料庫的整份資料」。少了這一段，只要有一條路徑能把
         * step 推到最後一步而中間某一步沒真的過，就會寫進半套資料。
         */
        for ($step = 1; $step < self::STEPS; $step++) {
            $errors = $this->stepErrors($step, $draft);

            if ($errors !== []) {
                /*
                 * 走到這裡代表 maxStep 說「驗過了」但 draft 說「沒有」——
                 * 正常流程進不來（每一步都是先驗過才推 maxStep）。留著是
                 * 因為它擋的是「未來有人多加一條寫 maxStep 的路徑」，
                 * 那時的症狀會是靜靜寫進半套資料。
                 */
                return LinkerResponse::validation($errors);
            }
        }

        $ticket = $this->createTicket($draft);

        $this->resetWizard();

        return $this->ok(['step' => 1, 'maxStep' => 1, 'savedCode' => $ticket->code])
            ->call('ui.toast', [
                'level' => 'success',
                'message' => __('ticket.created', ['code' => $ticket->code]),
            ])
            // 關掉彈出視窗。開關是客戶端狀態，伺服器只是寫一個值進去
            ->then('state.set', ['scope' => self::LIST_SCOPE, 'key' => self::MODAL, 'value' => false])
            // 清掉精靈的草稿，否則重畫後欄位還留著剛送出的內容
            ->then('state.clear', ['scope' => self::SCOPE])
            ->then('render.fragment', [
                'target' => '#ticket-wizard-host',
                'name' => TicketController::class,
                'params' => ['mode' => 'form', 'variant' => 'server'],
                'fresh' => true,
            ])
            ->then('render.fragment', [
                'target' => '#ticket-list-results',
                'name' => TicketController::class,
                'params' => ['mode' => 'results'] + $this->get('filters', []),
            ]);
    }

    /* 本地版精靈 -------------------------------------------------------- */

    /**
     * 一次收下全部欄位。
     *
     * 本地版的步驟切換完全在客戶端（data-state-set），伺服器不知道使用者
     * 走到哪一步，也不保管草稿 —— 整個流程只有這一個請求。
     *
     * 取捨寫清楚，不要以為兩個版本是等價的：
     *
     *   資料安全   一樣。product / category / title 全部在這裡重驗一次，
     *              前端送什麼都要過 stepErrors()
     *   流程安全   弱。伺服器不知道使用者有沒有真的走完三步，也擋不了
     *              「跳過第 2 步直接送出」—— 但那只會得到驗證失敗
     *   使用體驗   錯誤集中在最後才出現。所以失敗時要用 catch 動作把人
     *              送回出問題的那一步，否則錯誤訊息畫在看不到的面板上
     *   請求數     1（伺服器版是 3）
     *
     * 需要「第 5 步的 guard 跳不過去」那種保證就用伺服器版；
     * 三、四個欄位的短表單用這個版本，省掉兩趟往返。
     */
    #[Computable]
    #[Validate([
        'product' => 'nullable|string',
        'category' => 'nullable|string',
        'enable' => 'nullable',
        'title' => 'nullable|string',
        'description' => 'nullable|string',
    ])]
    public function quickSubmit(array $args): LinkerResponse
    {
        $draft = [];

        for ($step = 1; $step < self::STEPS; $step++) {
            $errors = $this->stepErrors($step, $args);

            if ($errors !== []) {
                /*
                 * catch 而不是 call：整通呼叫是失敗的，then 那幾步不會跑。
                 * 這一步的作用是把客戶端的 step 拉回出問題的那一張卡片 ——
                 * 不然 paintFieldErrors 會把訊息畫在 hidden 的面板裡，
                 * 使用者只會看到「按了沒反應」。
                 */
                return LinkerResponse::validation($errors)
                    ->catch('state.set', [
                        'scope' => self::QUICK_SCOPE,
                        'key' => 'step',
                        'value' => $step,
                    ]);
            }

            $draft += $this->stepValues($step, $args);
        }

        $ticket = $this->createTicket($draft);

        return $this->ok(['step' => 1, 'savedCode' => $ticket->code])
            ->call('ui.toast', [
                'level' => 'success',
                'message' => __('ticket.created', ['code' => $ticket->code]),
            ])
            ->then('state.set', ['scope' => self::LIST_SCOPE, 'key' => self::QUICK_MODAL, 'value' => false])
            ->then('state.clear', ['scope' => self::QUICK_SCOPE])
            ->then('render.fragment', [
                'target' => '#ticket-quick-wizard-host',
                'name' => TicketController::class,
                'params' => ['mode' => 'form', 'variant' => 'local'],
                'fresh' => true,
            ])
            ->then('render.fragment', [
                'target' => '#ticket-list-results',
                'name' => TicketController::class,
                'params' => ['mode' => 'results'] + $this->get('filters', []),
            ]);
    }

    /** 重新填寫。清掉伺服器的草稿，前端那份由 state.clear 收 */
    #[Computable]
    public function restart(array $args): LinkerResponse
    {
        $this->resetWizard();

        return $this->ok(['step' => 1, 'maxStep' => 1])
            ->call('state.clear', ['scope' => self::SCOPE])
            ->then('render.fragment', [
                'target' => '#ticket-wizard-host',
                'name' => TicketController::class,
                'params' => ['mode' => 'form', 'variant' => 'server'],
                'fresh' => true,
            ]);
    }

    /* ------------------------------------------------------------------ */

    /** 兩個版本共用的寫入點。code 由 TicketObserver 在 creating 時給 */
    protected function createTicket(array $draft): Ticket
    {
        return Ticket::create([
            'title' => $draft['title'],
            'description' => $draft['description'] ?? null,
            'product' => $draft['product'],
            'category' => $draft['category'],
            'status' => IssueStatus::Open->value,
            'enable' => (bool) ($draft['enable'] ?? true),
            'user_id' => (int) Auth::id(),
        ]);
    }

    protected function resetWizard(): void
    {
        // 只記進度與草稿。「現在在看第幾張卡片」是前端的事
        $this->set('maxStep', 1);
        $this->set('draft', []);
    }

    /**
     * 每一步自己的規則。
     *
     * @return array<string, array<int, string>> 欄位 => 訊息，空陣列代表通過
     */
    protected function stepErrors(int $step, array $values): array
    {
        $errors = [];

        if ($step === 1) {
            if (IssueProduct::tryFrom((string) ($values['product'] ?? '')) === null) {
                $errors['product'] = [__('ticket.validation.product')];
            }

            if (IssueCategory::tryFrom((string) ($values['category'] ?? '')) === null) {
                $errors['category'] = [__('ticket.validation.category')];
            }
        }

        if ($step === 2) {
            $title = trim((string) ($values['title'] ?? ''));

            if ($title === '' || mb_strlen($title) > 160) {
                $errors['title'] = [__('ticket.validation.title')];
            }

            // 上限跟著 migration 的 string() 走（255）—— 驗鬆了就是寫入時截斷
            if (mb_strlen((string) ($values['description'] ?? '')) > 255) {
                $errors['description'] = [__('ticket.validation.description')];
            }
        }

        return $errors;
    }

    /** 該步驟要收進草稿的欄位。沒列到的一律丟掉，前端多送也沒用 */
    protected function stepValues(int $step, array $values): array
    {
        return match ($step) {
            1 => [
                'product' => (string) $values['product'],
                'category' => (string) $values['category'],
                'enable' => filter_var($values['enable'] ?? true, FILTER_VALIDATE_BOOL),
            ],
            2 => [
                'title' => trim((string) $values['title']),
                'description' => trim((string) ($values['description'] ?? '')) ?: null,
            ],
            default => [],
        };
    }

    protected function query(array $filters)
    {
        return Ticket::query()
            ->reportedBy((int) Auth::id())
            ->matching($filters['keyword'] ?? '')
            ->status($filters['status'] ?? null)
            ->product($filters['product'] ?? null);
    }
}
