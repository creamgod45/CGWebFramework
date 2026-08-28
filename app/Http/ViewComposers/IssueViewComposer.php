<?php

namespace App\Http\ViewComposers;

use App\Enums\IssueCategory;
use App\Enums\IssueProduct;
use App\Enums\IssueStatus;
use App\Models\Issue;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * 使用者端列表要的資料。
 *
 * 篩選條件從 query string 讀 —— 正常導頁與 render-blade 兩條路徑
 * 共用同一個來源，後者由 IssueController::bridgeFilters() 搬進來。
 */
class IssueViewComposer
{
    public function compose(View $view): void
    {
        $user = Auth::user();

        if ($user === null) {
            $view->with(['issues' => collect(), 'issueFilters' => []]);

            return;
        }

        $request = request();

        $filters = [
            'keyword' => trim((string) $request->query('keyword', '')),
            'status' => (string) $request->query('status', ''),
            'product' => (string) $request->query('product', ''),
        ];

        $view->with([
            'issues' => Issue::query()
                ->reportedBy($user->id)
                ->matching($filters['keyword'])
                ->status($filters['status'] ?: null)
                ->product($filters['product'] ?: null)
                // 列表要顯示這些欄位，不 eager load 就是 N+1
                ->with(['handler', 'customer'])
                ->withCount('files')
                ->latest('updated_at')
                ->paginate(config('issue.per_page', 10))
                ->withQueryString(),
            'issueFilters' => $filters,
            'issueStatuses' => IssueStatus::options(),
            'issueProducts' => IssueProduct::options(),
            'issueCategories' => IssueCategory::options(),
        ]);
    }
}
