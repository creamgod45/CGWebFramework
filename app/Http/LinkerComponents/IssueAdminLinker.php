<?php

namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Enums\IssueStatus;
use App\Http\Controllers\IssueAdminController;
use App\Models\Issue;
use App\Models\User;
use App\Support\Issue\IssueService;
use App\Support\Linker\LinkerResponse;
use Illuminate\Support\Facades\Auth;

/**
 * 問題單 —— 管理端表格。
 *
 * 跟使用者端分成兩個元件而不是一個加 if：兩邊能做的事完全不同，
 * 混在一起的話「哪些人能做什麼」會散進方法內部，稽核時看不出來。
 * 分開之後，管理端的攻擊面就是這個檔案裡的 #[Computable] 清單。
 *
 * 表格的三件事各自由不同的層負責：
 *   勾選     —— 客戶端狀態（data-state-*），選了什麼不需要伺服器知道
 *   排序分頁 —— 伺服器端狀態（這個元件的 state），因為要跟著查詢走
 *   資料列   —— renderBlade 片段，HTML 不經過 linker
 *
 * 批次動作把選取的 id 當參數送上來 —— **每一個都要重新過 policy**，
 * 前端送什麼清單都不算數。
 */
class IssueAdminLinker extends LinkerComponent
{
    public static string $alias = 'issueAdmin';

    /**
     * 掛載點只有 partials/admin/issue/table.blade.php（admin.issue.index）。
     *
     * 管理端路由刻意不放在 issue.* 底下（見 routes/web.php 的註解），
     * 所以這裡也不能寫成 issue.*，那會把使用者端的頁面一起放進來。
     */
    public function allowsRefererUrls(): array
    {
        return ['admin.issue.*'];
    }

    /** 允許排序的欄位。白名單，不是把前端字串塞進 orderBy */
    protected const SORTABLE = ['code', 'status', 'product', 'updated_at', 'created_at'];

    public function mount(array $params = []): void
    {
        $this->set('filters', ['keyword' => '', 'status' => '', 'product' => '', 'handler' => '']);
        $this->set('sort', ['by' => 'updated_at', 'dir' => 'desc']);
        $this->set('page', 1);
    }

    /* 表格控制 ---------------------------------------------------------- */

    #[Computable]
    #[Validate([
        'keyword' => 'nullable|string|max:64',
        'status' => 'nullable|string',
        'product' => 'nullable|string',
        'handler' => 'nullable|string',
    ])]
    public function filter(array $args): LinkerResponse
    {
        if (! $this->allowed()) {
            return LinkerResponse::policy();
        }

        $this->set('filters', [
            'keyword' => trim($args['keyword'] ?? ''),
            'status' => (string) ($args['status'] ?? ''),
            'product' => (string) ($args['product'] ?? ''),
            'handler' => (string) ($args['handler'] ?? ''),
        ]);

        // 換條件要回第一頁，否則會停在一個不存在的頁碼上
        $this->set('page', 1);

        return $this->table(['matchCount' => $this->query()->count()]);
    }

    /**
     * 排序。同一個欄位再點一次就換方向 —— 這個「再點一次」的狀態
     * 也在伺服器，所以重新整理之後排序還在。
     */
    #[Computable]
    #[Validate(['by' => 'required|string'])]
    public function sort(array $args): LinkerResponse
    {
        if (! $this->allowed()) {
            return LinkerResponse::policy();
        }

        $by = in_array($args['by'], self::SORTABLE, true) ? $args['by'] : 'updated_at';
        $current = $this->get('sort', ['by' => 'updated_at', 'dir' => 'desc']);

        $this->set('sort', [
            'by' => $by,
            'dir' => ($current['by'] === $by && $current['dir'] === 'asc') ? 'desc' : 'asc',
        ]);

        return $this->table();
    }

    #[Computable]
    #[Validate(['page' => 'required|integer|min:1'])]
    public function page(array $args): LinkerResponse
    {
        if (! $this->allowed()) {
            return LinkerResponse::policy();
        }

        $this->set('page', (int) $args['page']);

        return $this->table();
    }

    /* 單列動作 ---------------------------------------------------------- */

    /** 指派處理者。null 代表收回，前一個處理者會被留在接手者裡 */
    #[Computable]
    #[Validate(['id' => 'required|integer', 'user' => 'nullable|integer'])]
    public function assign(array $args): LinkerResponse
    {
        $issue = Issue::find((int) $args['id']);

        if ($issue === null) {
            return LinkerResponse::service(__('issue.missing'));
        }

        if (! Auth::user()->can('assign', $issue)) {
            return LinkerResponse::policy();
        }

        // ?? null：#[Validate] 的 nullable 代表「可以不送」，validated()
        // 不會補上缺席的 key，直接讀就是 undefined array key
        $target = $args['user'] ?? null;
        $handler = $target ? User::find((int) $target) : null;

        if ($target && $handler === null) {
            return LinkerResponse::validation(['user' => [__('issue.validation.handler')]]);
        }

        app(IssueService::class)->assignHandler($issue, Auth::user(), $handler);

        return $this->table()
            ->call('ui.toast', [
                'level' => 'success',
                'message' => __('issue.assigned', ['code' => $issue->code, 'name' => $handler->name ?? '—']),
            ]);
    }

    /** 單列改狀態。走的是處理者的轉移表，比開單者寬 */
    #[Computable]
    #[Validate(['id' => 'required|integer', 'status' => 'required|string'])]
    public function status(array $args): LinkerResponse
    {
        $issue = Issue::find((int) $args['id']);
        $target = IssueStatus::tryFrom($args['status']);

        if ($issue === null || $target === null) {
            return LinkerResponse::service(__('issue.missing'));
        }

        if (! Auth::user()->can('transition', $issue)) {
            return LinkerResponse::policy();
        }

        $done = app(IssueService::class)->transition($issue, Auth::user(), $target, asHandler: true);

        if (! $done) {
            return LinkerResponse::service(__('issue.transition_denied', [
                'from' => $issue->status->label(),
                'to' => $target->label(),
            ]));
        }

        return $this->table()->call('ui.toast', [
            'level' => 'success',
            'message' => __('issue.status_changed', ['status' => $target->label()]),
        ]);
    }

    /* 批次動作 ---------------------------------------------------------- */

    /**
     * 批次改狀態。
     *
     * 選取清單是客戶端狀態，所以**完全不可信** —— 每一張單都要重新
     * 過 policy 與轉移規則。擋下來的不是錯誤，是正常結果：回報「成功幾張、
     * 跳過幾張」比整批失敗有用。
     */
    #[Computable]
    #[Validate(['ids' => 'required|array|max:200', 'ids.*' => 'integer', 'status' => 'required|string'])]
    public function bulkStatus(array $args): LinkerResponse
    {
        $target = IssueStatus::tryFrom($args['status']);

        if ($target === null) {
            return LinkerResponse::validation(['status' => [__('issue.validation.status')]]);
        }

        $service = app(IssueService::class);
        $actor = Auth::user();
        $done = 0;
        $skipped = 0;

        foreach (Issue::whereKey($args['ids'])->get() as $issue) {
            if (! $actor->can('transition', $issue)) {
                $skipped++;

                continue;
            }

            $service->transition($issue, $actor, $target, asHandler: true) ? $done++ : $skipped++;
        }

        return $this->table(['selected' => []])
            ->call('ui.toast', [
                'level' => $done > 0 ? 'success' : 'warning',
                'message' => __('issue.bulk_result', ['done' => $done, 'skipped' => $skipped]),
            ])
            // 動作做完把勾選清掉，否則使用者會對著已經變更的列再按一次
            ->then('state.clear', ['scope' => 'issueAdminSelection']);
    }

    /** 批次指派 */
    #[Computable]
    #[Validate(['ids' => 'required|array|max:200', 'ids.*' => 'integer', 'user' => 'required|integer'])]
    public function bulkAssign(array $args): LinkerResponse
    {
        $handler = User::find((int) $args['user']);

        if ($handler === null) {
            return LinkerResponse::validation(['user' => [__('issue.validation.handler')]]);
        }

        $service = app(IssueService::class);
        $actor = Auth::user();
        $done = 0;
        $skipped = 0;

        foreach (Issue::whereKey($args['ids'])->get() as $issue) {
            if (! $actor->can('assign', $issue)) {
                $skipped++;

                continue;
            }

            $service->assignHandler($issue, $actor, $handler);
            $done++;
        }

        return $this->table(['selected' => []])
            ->call('ui.toast', [
                'level' => $done > 0 ? 'success' : 'warning',
                'message' => __('issue.bulk_result', ['done' => $done, 'skipped' => $skipped]),
            ])
            ->then('state.clear', ['scope' => 'issueAdminSelection']);
    }

    /** 批次刪除。只有管理員的 policy 過得了，所以不需要再判斷角色 */
    #[Computable]
    #[Validate(['ids' => 'required|array|max:200', 'ids.*' => 'integer'])]
    public function bulkDelete(array $args): LinkerResponse
    {
        $actor = Auth::user();
        $done = 0;
        $skipped = 0;

        foreach (Issue::whereKey($args['ids'])->get() as $issue) {
            if (! $actor->can('delete', $issue)) {
                $skipped++;

                continue;
            }

            $issue->delete();
            $done++;
        }

        return $this->table(['selected' => []])
            ->call('ui.toast', [
                'level' => $done > 0 ? 'success' : 'warning',
                'message' => __('issue.bulk_result', ['done' => $done, 'skipped' => $skipped]),
            ])
            ->then('state.clear', ['scope' => 'issueAdminSelection']);
    }

    /* ------------------------------------------------------------------ */

    protected function allowed(): bool
    {
        return Auth::user()?->can('viewAdmin', Issue::class) ?? false;
    }

    /** 每個動作最後都回同一塊：重畫表格。差別只在 data 與 toast */
    protected function table(array $data = []): LinkerResponse
    {
        $state = $this->get('filters', []) + [
            'sort' => $this->get('sort.by', 'updated_at'),
            'dir' => $this->get('sort.dir', 'desc'),
            'page' => (string) $this->get('page', 1),
        ];

        return $this->ok($data + [
            'sortBy' => $this->get('sort.by', 'updated_at'),
            'sortDir' => $this->get('sort.dir', 'desc'),
            'page' => $this->get('page', 1),
        ])->call('render.fragment', [
            'target' => '#issue-admin-rows',
            'name' => IssueAdminController::class,
            'params' => ['mode' => 'rows'] + array_map('strval', $state),
        ]);
    }

    protected function query()
    {
        $filters = $this->get('filters', []);

        return Issue::query()
            ->matching($filters['keyword'] ?? '')
            ->status($filters['status'] ?? null)
            ->product($filters['product'] ?? null)
            ->when($filters['handler'] ?? '', fn ($q, $id) => $q->where('handler_id', (int) $id));
    }
}
