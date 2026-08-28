<?php

namespace App\Http\ViewComposers;

use App\Enums\IssueProduct;
use App\Enums\IssueStatus;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * 管理端表格要的資料。
 *
 * 排序欄位有白名單：把 query string 直接塞進 orderBy 是 SQL 注入
 * 以外的另一種洞 —— 使用者可以拿沒有索引的欄位排序，讓每次查詢全表掃描。
 */
class IssueAdminViewComposer
{
    protected const SORTABLE = ['code', 'status', 'product', 'updated_at', 'created_at'];

    public function compose(View $view): void
    {
        if (Auth::user()?->can('viewAdmin', Issue::class) !== true) {
            $view->with(['issues' => collect(), 'adminFilters' => []]);

            return;
        }

        $request = request();

        $filters = [
            'keyword' => trim((string) $request->query('keyword', '')),
            'status' => (string) $request->query('status', ''),
            'product' => (string) $request->query('product', ''),
            'handler' => (string) $request->query('handler', ''),
        ];

        $sort = (string) $request->query('sort', 'updated_at');
        $sort = in_array($sort, self::SORTABLE, true) ? $sort : 'updated_at';
        $dir = $request->query('dir') === 'asc' ? 'asc' : 'desc';

        $view->with([
            'issues' => Issue::query()
                ->matching($filters['keyword'])
                ->status($filters['status'] ?: null)
                ->product($filters['product'] ?: null)
                ->when($filters['handler'], fn ($q, $id) => $q->where('handler_id', (int) $id))
                ->with(['handler', 'reporter', 'customer'])
                ->withCount(['files', 'assignees', 'revisions'])
                ->orderBy($sort, $dir)
                ->paginate(config('issue.admin_per_page', 20))
                ->withQueryString(),
            'adminFilters' => $filters,
            'adminSort' => ['by' => $sort, 'dir' => $dir],
            'issueStatuses' => IssueStatus::options(),
            'issueProducts' => IssueProduct::options(),
            // 指派下拉：能當處理者的人。這裡先給全部使用者，
            // 真的要限制就在這裡加條件（例如只列有 support 角色的）
            'handlers' => User::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
