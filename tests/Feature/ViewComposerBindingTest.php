<?php

use App\Http\ViewComposers\TicketViewComposer;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| View composer 的綁定
|--------------------------------------------------------------------------
| composer 是「每個 view 渲染一次」，不是「每個請求一次」。五個模組的結構
| 都是 pages.X.index → @include partials.X.list → @include partials.X.results，
| 三個名稱全綁上去就會跑三次 compose()，而 compose() 裡有分頁查詢。
|
| 這裡擋兩件事：
|   1. index 被重新綁回去（多跑一次查詢，而且不會有任何症狀）
|   2. list / results 的綁定被拿掉（render-blade 直接渲染那些 partial 時
|      會變成 Undefined variable，而那條路徑不經過 index）
*/

it('列表頁不會重複跑列表查詢', function () {
    $user = User::factory()->create();
    Ticket::factory()->count(3)->create(['user_id' => $user->id]);

    DB::enableQueryLog();

    $this->actingAs($user)->get(route('ticket.index'))->assertOk();

    /*
     * paginate() 的 count 查詢每次 compose() 恰好一次，所以數它就等於
     * 數 compose() 跑了幾次。
     *
     * 2 = partials.ticket.list + partials.ticket.results。
     * 綁回 pages.ticket.index 會變成 3 —— 那是這個測試在擋的東西。
     * 哪天 composer 改成單例並記憶化，這裡會變成 1，那時要一起改。
     */
    $composerRuns = collect(DB::getQueryLog())
        ->filter(fn (array $log) => str_contains($log['query'], 'tickets')
            && str_contains($log['query'], 'count(*)'))
        ->count();

    expect($composerRuns)->toBe(2);
});

it('render-blade 直接渲染 results 時 composer 仍然供資料', function () {
    $user = User::factory()->create();
    $ticket = Ticket::factory()->create(['user_id' => $user->id]);

    $this->actingAs($user);

    // 這是 renderCallSafely(mode=results) 走的那個 view，不經過 pages.ticket.index
    expect(view('partials.ticket.results')->render())->toContain($ticket->code);
});

it('拿掉 index 綁定之後，各模組的列表頁照常渲染', function (string $route) {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route($route))->assertOk();
})->with([
    'ticket.index',
    'customer.index',
    'note.index',
    'issue.index',
    'file.index',
]);

it('工單 composer 不再供應沒有人用的客戶清單', function () {
    $user = User::factory()->create();

    $this->actingAs($user);

    /*
     * tickets 這張表沒有 customer_id，開單精靈也沒有客戶欄位。
     * 供應它等於每次 compose() 白跑一個查詢 —— 而 compose() 一次頁面
     * 載入會跑好幾次。哪天真的要掛客戶，要先加 migration 的欄位。
     *
     * 直接呼叫 compose()：composer 是在 render 時才觸發的，
     * 對還沒渲染的 view 呼叫 getData() 拿不到它寫進去的東西。
     */
    $view = view('partials.ticket.results');

    app(TicketViewComposer::class)->compose($view);

    expect($view->getData())->not->toHaveKey('customers')
        ->and($view->getData())->toHaveKeys([
            'tickets', 'ticketFilters', 'ticketStatuses', 'ticketProducts',
        ]);
});
