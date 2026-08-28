<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * 問題單 —— 使用者端的 HTML 來源。
 *
 * 這支只做一件事：把片段渲染出來。所有業務決策在 IssueLinker，
 * 所有寫入在 IssueService。controller 不再是「什麼都塞」的地方。
 *
 * 模式：
 *   list    —— 外殼（篩選列 + 表單 + 注入點）。page 模式時自帶選單
 *   results —— 只有清單。篩選改變時只換這一塊，篩選欄的焦點不會掉
 *   form    —— 新增 / 編輯表單
 *   detail  —— 單張明細（含編輯紀錄）
 *   page    —— 明細 + 選單，整頁換頁用
 */
class IssueController extends Controller
{
    use CanRenderCallSafely;

    public function index()
    {
        return view('pages.issue.index');
    }

    public function view(Issue $issue)
    {
        Gate::authorize('view', $issue);

        return view('pages.issue.view', ['issue' => $this->load($issue)]);
    }

    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        // /render-blade 是公開路由，授權一定要自己做
        abort_unless(auth()->check(), 403);

        $mode = $params['mode'] ?? 'form';
        $id = (int) ($params['id'] ?? 0);

        if (in_array($mode, ['list', 'results'], true)) {
            $this->bridgeFilters($params);

            return $mode === 'results'
                ? view('partials.issue.results')
                // standalone 看 method 不看 mode：components 模式自帶選單的話
                // 會在元件裡長出第二個頁首
                : view('partials.issue.list', ['standalone' => $method === 'page']);
        }

        $issue = null;

        if ($id > 0) {
            $issue = $this->load(Issue::findOrFail($id));
            Gate::authorize(in_array($mode, ['detail', 'page'], true) ? 'view' : 'update', $issue);
        }

        if (in_array($mode, ['detail', 'page'], true)) {
            abort_unless($issue !== null, 404);

            return view(
                $mode === 'page' ? 'partials.issue.page' : 'partials.issue.detail',
                ['issue' => $issue, 'standalone' => $mode === 'page']
            );
        }

        // customers 由 IssueViewComposer 供應（它也綁在 partials.issue.form 上），
        // 這裡再查一次只會讓兩條路徑有機會不一致
        return view('partials.issue.form', ['issue' => $issue]);
    }

    /* ------------------------------------------------------------------ */

    protected function load(Issue $issue): Issue
    {
        // 明細要顯示這些，不 eager load 就是 N+1
        $issue->load(['customer', 'handler', 'assignees', 'files', 'revisions.user']);

        /*
         * 留言另外查，因為要依權限過濾內部備註。
         *
         * 過濾在查詢層而不是模板的 if：模板漏一個判斷就是內部備註外洩，
         * 查詢層漏掉則是「什麼都看不到」—— 前者悄悄出事，後者馬上被發現。
         */
        $issue->setRelation(
            'comments',
            $issue->comments()
                ->visibleTo(auth()->user()?->can('viewInternal', $issue) ?? false)
                ->get()
        );

        return $issue;
    }

    /**
     * render-blade 的 params 搬進 query string。
     * IssueViewComposer 對兩條路徑只認一種來源，而正常導頁只有 query string。
     */
    protected function bridgeFilters(array $params): void
    {
        // 空值不進 query：分頁連結會帶著 query 走（withQueryString），
        // 加了空的就會變成 ?keyword=&status=&product=&page=2
        request()->query->add(array_filter([
            'keyword' => (string) ($params['keyword'] ?? ''),
            'status' => (string) ($params['status'] ?? ''),
            'product' => (string) ($params['product'] ?? ''),
        ], fn ($value) => $value !== ''));
    }
}
