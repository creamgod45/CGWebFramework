<?php

namespace App\Http\ViewComposers;

use App\Enums\IssueProduct;
use App\Enums\IssueStatus;
use App\Models\Ticket;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * 使用者端列表要的資料。
 *
 * 篩選條件從 query string 讀 —— 正常導頁與 render-blade 兩條路徑
 * 共用同一個來源，後者由 TicketController::bridgeFilters() 搬進來。
 *
 * 只給列表要的東西。開單精靈的選項全部來自 enum，不經過這裡 ——
 * 綁定清單也刻意不含 partials.ticket.form，見 AppServiceProvider。
 */
class TicketViewComposer
{
    public function compose(View $view): void
    {
        $user = Auth::user();

        if ($user === null) {
            $view->with(['tickets' => collect(), 'ticketFilters' => []]);

            return;
        }

        $request = request();

        $filters = [
            'keyword' => trim((string) $request->query('keyword', '')),
            'status' => (string) $request->query('status', ''),
            'product' => (string) $request->query('product', ''),
        ];

        /*
         * 這裡沒有 customers。
         *
         * 曾經有 —— 那是從問題單抄過來的，但 tickets 這張表沒有 customer_id，
         * 開單精靈也沒有客戶欄位。它是死資料，而 composer 一次頁面載入會跑
         * 好幾次，等於每次載入白跑好幾個查詢。
         *
         * 哪天工單真的要掛客戶，要一起加的是 migration 的欄位與表單的下拉，
         * 不是只把這一行補回來。
         */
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
            // 篩選列的兩個下拉。分類沒有出現在篩選列，所以不供應
            'ticketStatuses' => IssueStatus::options(),
            'ticketProducts' => IssueProduct::options(),
        ]);
    }
}
