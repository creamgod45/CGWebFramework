<?php

namespace App\Http\LinkerComponents;

use App\Attributes\Linker\Authorize;
use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Enums\IssueCategory;
use App\Enums\IssueProduct;
use App\Enums\IssueStatus;
use App\Http\Controllers\IssueController;
use App\Models\Issue;
use App\Support\Issue\IssueService;
use App\Support\Linker\LinkerResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * 問題單 —— 使用者端。
 *
 * 這一支面對的是「開單的人」：查自己的單、開新單、補內容、確認關單。
 * 管理端是另一個元件（IssueAdminLinker），因為兩者的權限與可用動作
 * 完全不同 —— 用同一個元件加 if 判斷的話，「哪些人能做什麼」就散在
 * 方法內部，看不出來。
 *
 * 這裡不回 HTML：清單與表單都是回一個 render.fragment 動作，
 * 讓 renderBlade 去要。附件走 FileDrop，只有 file id 進來。
 */
class IssueLinker extends LinkerComponent
{
    public static string $alias = 'issue';

    /**
     * 掛載點：partials/issue/list.blade.php（issue.index）、
     * partials/issue/page.blade.php 與 pages/issue/view.blade.php（issue.view）。
     *
     * 管理端是另一條路由（admin.issue.*），不在這裡 —— 那是 IssueAdminLinker
     * 的事，兩邊的可用動作本來就不一樣。
     */
    public function allowsRefererUrls(): array
    {
        return ['issue.*'];
    }

    public function mount(array $params = []): void
    {
        $this->set('editing', null);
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
            // enum 值不在清單裡就當成沒篩選，不要丟錯 —— 這是查詢不是寫入
            'status' => $this->validEnum($args['status'] ?? '', IssueStatus::class),
            'product' => $this->validEnum($args['product'] ?? '', IssueProduct::class),
        ];

        $this->set('filters', $filters);

        $count = $this->query($filters)->count();

        return $this->ok([
            'matchCount' => $count,
            'hasFilter' => $filters !== ['keyword' => '', 'status' => '', 'product' => ''],
        ])->call('render.fragment', [
            'target' => '#issue-list-results',
            'name' => IssueController::class,
            'params' => ['mode' => 'results'] + $filters,
        ]);
    }

    /* 表單 -------------------------------------------------------------- */

    /** 切到編輯。哪一張單記在伺服器，save() 不需要相信前端 */
    #[Computable]
    #[Validate(['id' => 'required|integer'])]
    #[Authorize('update', Issue::class)]
    public function edit(array $args): LinkerResponse
    {
        $this->set('editing', (int) $args['id']);

        return $this->ok(['editing' => (int) $args['id']])
            ->call('state.clear', ['scope' => 'issueForm'])
            ->then('render.fragment', [
                'target' => '#issue-form-host',
                'name' => IssueController::class,
                'params' => ['mode' => 'form', 'id' => (string) $args['id']],
                'fresh' => true,
            ])
            ->then('dom.scrollTo', ['target' => '#issue-form-host'])
            ->then('form.focus', ['target' => '[name=subject]']);
    }

    #[Computable]
    public function reset(array $args): LinkerResponse
    {
        $this->set('editing', null);

        return $this->ok(['editing' => null])
            ->call('state.clear', ['scope' => 'issueForm'])
            ->then('render.fragment', [
                'target' => '#issue-form-host',
                'name' => IssueController::class,
                'params' => ['mode' => 'form'],
                'fresh' => true,
            ]);
    }

    /**
     * 開單或更新。
     *
     * 走哪一條由伺服器狀態決定。附件欄位收的是 FileDrop 完成後的 id 清單
     * （逗號分隔的字串或陣列都吃），檔案位元組永遠不經過 linker。
     */
    #[Computable]
    #[Validate([
        'subject' => 'required|string|max:160',
        'description' => 'required|string|max:8000',
        'product' => 'required|string',
        'category' => 'required|string',
        'customer_id' => 'nullable|integer',
        'files' => 'nullable',
    ])]
    public function save(array $args): LinkerResponse
    {
        $user = Auth::user();
        $editing = $this->get('editing');
        $issue = $editing ? Issue::find($editing) : null;

        if ($editing && $issue === null) {
            return LinkerResponse::expired();
        }

        if ($issue && ! $user->can('update', $issue)) {
            return LinkerResponse::policy();
        }

        $errors = $this->validateChoices($args, $user->id);

        if ($errors !== []) {
            return LinkerResponse::validation($errors);
        }

        $data = [
            'subject' => $args['subject'],
            'description' => $args['description'],
            'product' => $args['product'],
            'category' => $args['category'],
            'customer_id' => $args['customer_id'] ?: null,
        ];

        $files = $this->fileIds($args['files'] ?? null);
        $service = app(IssueService::class);

        $issue = $issue
            ? $service->update($issue, $user, $data, $files)
            : $service->create($user, $data, $files);

        $this->set('editing', null);

        return $this->ok(['editing' => null, 'savedCode' => $issue->code])
            ->call('ui.toast', [
                'level' => 'success',
                'message' => __($editing ? 'issue.updated' : 'issue.created', ['code' => $issue->code]),
            ])
            ->then('state.clear', ['scope' => 'issueForm'])
            ->then('render.fragment', [
                'target' => '#issue-form-host',
                'name' => IssueController::class,
                'params' => ['mode' => 'form'],
                'fresh' => true,
            ])
            ->then('render.fragment', [
                'target' => '#issue-list-results',
                'name' => IssueController::class,
                'params' => ['mode' => 'results'] + $this->get('filters', []),
            ]);
    }

    /**
     * 開單者自己改狀態。
     *
     * 能改成什麼由 IssueStatus::allowedForReporter() 決定 —— 使用者只有
     * 「補資料（回到處理中）」與「確認關單」兩條路，改不成 progress。
     * 前端送什麼都要過 IssueService::transition()。
     */
    #[Computable]
    #[Validate(['id' => 'required|integer', 'status' => 'required|string'])]
    #[Authorize('transition', Issue::class)]
    public function changeStatus(array $args): LinkerResponse
    {
        $issue = Issue::find($args['id']);
        $target = IssueStatus::tryFrom($args['status']);

        if ($issue === null || $target === null) {
            return LinkerResponse::service(__('issue.missing'));
        }

        $done = app(IssueService::class)->transition($issue, Auth::user(), $target, asHandler: false);

        if (! $done) {
            return LinkerResponse::service(__('issue.transition_denied', [
                'from' => $issue->status->label(),
                'to' => $target->label(),
            ]));
        }

        return $this->ok(['status' => $target->value])
            ->call('ui.toast', ['level' => 'success', 'message' => __('issue.status_changed', ['status' => $target->label()])])
            ->then('render.fragment', [
                'target' => '#issue-detail-host',
                'name' => IssueController::class,
                'params' => ['mode' => 'detail', 'id' => (string) $issue->id],
            ]);
    }

    /* 往返訊息 ---------------------------------------------------------- */

    /**
     * 回覆。
     *
     * 這一支同時服務三種身分（開單者、處理者、接手者）—— 誰能說話由
     * IssuePolicy::comment() 決定，誰能寫內部備註由 viewInternal() 決定。
     * 兩個判斷都在伺服器：前端把 internal 送成 true 也要先過那一關。
     *
     * 沒有用 #[Authorize] 是因為這裡要分兩段判斷（能不能留言、能不能寫
     * 內部備註），而那個屬性只表達得了一個。
     */
    #[Computable]
    #[Validate([
        'id' => 'required|integer',
        'body' => 'required|string|max:4000',
        'internal' => 'nullable|boolean',
    ])]
    public function reply(array $args): LinkerResponse
    {
        $user = Auth::user();
        $issue = Issue::find($args['id']);

        if ($issue === null) {
            return LinkerResponse::service(__('issue.missing'));
        }

        if (! $user->can('comment', $issue)) {
            // 已結案的單也走這裡 —— 對使用者來說「不能留言」就是不能留言，
            // 不需要再細分原因
            return LinkerResponse::policy(
                $issue->isClosed() ? __('issue.closed_no_comment') : null
            );
        }

        $internal = filter_var($args['internal'] ?? false, FILTER_VALIDATE_BOOL);

        // 開單者把 internal 打勾（或直接送 true）也不算數
        if ($internal && ! $user->can('viewInternal', $issue)) {
            return LinkerResponse::policy();
        }

        app(IssueService::class)->comment($issue, $user, $args['body'], $internal);

        return $this->ok(['replied' => true])
            ->call('ui.toast', ['level' => 'success', 'message' => __('issue.replied')])
            // 清掉草稿，否則重畫後輸入框還留著剛送出的內容
            ->then('state.clear', ['scope' => 'issueReply'])
            ->then('render.fragment', [
                'target' => '#issue-detail-host',
                'name' => IssueController::class,
                'params' => ['mode' => 'detail', 'id' => (string) $issue->id],
            ]);
    }

    /* ------------------------------------------------------------------ */

    protected function query(array $filters)
    {
        return Issue::query()
            ->reportedBy((int) Auth::id())
            ->matching($filters['keyword'] ?? '')
            ->status($filters['status'] ?? null)
            ->product($filters['product'] ?? null);
    }

    /** enum 值檢查。不合法就當「沒選」，查詢用的東西不需要丟錯 */
    protected function validEnum(string $value, string $enum): string
    {
        return $enum::tryFrom($value) !== null ? $value : '';
    }

    /**
     * 下拉選單的值要驗，而且客戶必須是自己的 ——
     * 少了後面那句就能把單掛到別人的客戶底下（寫入型 IDOR）。
     */
    protected function validateChoices(array $args, int $userId): array
    {
        $errors = [];

        if (IssueProduct::tryFrom($args['product']) === null) {
            $errors['product'] = [__('issue.validation.product')];
        }

        if (IssueCategory::tryFrom($args['category']) === null) {
            $errors['category'] = [__('issue.validation.category')];
        }

        if (! empty($args['customer_id'])) {
            $owned = \App\Models\Customer::whereKey($args['customer_id'])
                ->where('user_id', $userId)
                ->exists();

            if (! $owned) {
                $errors['customer_id'] = [__('issue.validation.customer')];
            }
        }

        return $errors;
    }

    /** files 可以是陣列或逗號分隔字串（FileDrop 的隱藏欄位是後者） */
    protected function fileIds(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }

        return array_filter(explode(',', (string) $raw));
    }
}
