<?php

namespace App\Http\Controllers;

use App\Models\Issue;
use App\Models\User;
use App\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * 問題單 —— 管理端的 HTML 來源。
 *
 * 與使用者端分開的理由跟 Linker 一樣：兩邊看到的資料範圍不同
 * （管理端看全部），混在一支 controller 裡就會變成到處 if。
 *
 * 模式：
 *   table —— 外殼（工具列 + 表頭 + 注入點）
 *   rows  —— 只有資料列 + 分頁。排序、篩選、批次動作完成後只換這一塊
 */
class IssueAdminController extends Controller
{
    use CanRenderCallSafely;

    public function index()
    {
        Gate::authorize('viewAdmin', Issue::class);

        return view('pages.admin.issue.index');
    }

    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        abort_unless(auth()->check(), 403);

        // 管理端的每一個片段都要過這道 —— render-blade 是公開路由，
        // 沒有這句的話任何登入者都能拉到全部問題單的 HTML
        Gate::authorize('viewAdmin', Issue::class);

        $this->bridgeFilters($params);

        $mode = $params['mode'] ?? 'table';

        return $mode === 'rows'
            ? view('partials.admin.issue.rows')
            : view('partials.admin.issue.table', ['standalone' => $method === 'page']);
    }

    /* ------------------------------------------------------------------ */

    protected function bridgeFilters(array $params): void
    {
        request()->query->add([
            'keyword' => (string) ($params['keyword'] ?? ''),
            'status' => (string) ($params['status'] ?? ''),
            'product' => (string) ($params['product'] ?? ''),
            'handler' => (string) ($params['handler'] ?? ''),
            'sort' => (string) ($params['sort'] ?? 'updated_at'),
            'dir' => (string) ($params['dir'] ?? 'desc'),
            'page' => (string) ($params['page'] ?? 1),
        ]);
    }
}
