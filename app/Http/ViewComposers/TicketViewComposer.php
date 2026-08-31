<?php

namespace App\Http\ViewComposers;

use App\Enums\IssueCategory;
use App\Enums\IssueProduct;
use App\Enums\IssueStatus;
use App\Models\Customer;
use App\Models\Ticket;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * 使用者端列表要的資料。
 *
 * 篩選條件從 query string 讀 —— 正常導頁與 render-blade 兩條路徑
 * 共用同一個來源，後者由 IssueController::bridgeFilters() 搬進來。
 */
class TicketViewComposer
{
    public function compose(View $view): void
    {
        $user = Auth::user();

        if ($user === null) {
            $view->with(['tickets' => collect(), 'ticketFilters' => [], 'customers' => collect()]);

            return;
        }

        $request = request();

        $filters = [
            'keyword' => trim((string) $request->query('keyword', '')),
            'status' => (string) $request->query('status', ''),
            'product' => (string) $request->query('product', ''),
        ];

        $view->with([
            'tickets' => Ticket::query()
                ->reportedBy($user->id)
                ->matching($filters['keyword'])
                ->status($filters['status'] ?: null)
                ->product($filters['product'] ?: null)
                ->latest('updated_at')
                ->paginate(10)
                ->withQueryString(),
            'ticketFilters' => $filters,
            /*
             * 表單的客戶下拉。放在 composer 而不是只由 controller 傳：
             * 表單有兩個入口 —— 列表頁 @include（建立模式）與
             * renderCallSafely(mode=form)（編輯模式）。只有後者傳的話，
             * 建立模式的下拉會是空的，而且不會報錯（$customers ?? collect()
             * 靜靜吞掉）。這是實測回報的。
             *
             * 只列自己的客戶：下拉本身就是一道邊界，伺服器再驗一次。
             */
            'customers' => Customer::where('user_id', $user->id)->orderBy('name')->get(),
            'ticketStatuses' => IssueStatus::options(),
            'ticketProducts' => IssueProduct::options(),
            'ticketCategories' => IssueCategory::options(),
        ]);
    }
}
