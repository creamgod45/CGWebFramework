<?php

use App\Enums\IssueStatus;
use App\Http\LinkerComponents\TicketLinker;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Linker\LinkerResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| 開單精靈
|--------------------------------------------------------------------------
| 重點只有一個：步驟守衛在伺服器。前端把 step 改成任何數字、直接呼叫
| submit、或跳過中間某一步，都不能寫進半套資料。
|
| 呼叫走 dispatch() 而不是打 /linker/call —— 那條路要 CSRF、實例 id 與
| rev，測的會變成 LinkerController；這裡要測的是元件本身的規則。
*/

function wizard(User $user): TicketLinker
{
    return TicketLinker::mountNew($user->id);
}

it('第一步選項不合法時擋下來', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = wizard($user)->dispatch('next', [
        'step' => 1,
        'product' => 'not-a-product',
        'category' => 'bug',
    ], $user->id);

    expect($response->ok)->toBeFalse()
        ->and($response->kind)->toBe(LinkerResponse::KIND_VALIDATION)
        ->and($response->errors)->toHaveKey('product');
});

it('第二步沒填主旨時擋下來', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $linker = wizard($user);
    $linker->dispatch('next', ['step' => 1, 'product' => 'core', 'category' => 'bug'], $user->id);

    $response = $linker->dispatch('next', [
        'step' => 2,
        'title' => '   ',
        'description' => 'x',
    ], $user->id);

    expect($response->kind)->toBe(LinkerResponse::KIND_VALIDATION)
        ->and($response->errors)->toHaveKey('title');
});

it('送出還沒解鎖的步驟會回 conflict', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    // 伺服器只解鎖到第 1 步，前端硬送第 3 步的內容
    $response = wizard($user)->dispatch('next', [
        'step' => 3,
        'title' => '跳過前面兩步',
    ], $user->id);

    expect($response->kind)->toBe(LinkerResponse::KIND_CONFLICT);

    // 而且草稿一個字都沒被寫進去
    expect(Ticket::count())->toBe(0);
});

it('回頭改過的值會蓋掉草稿裡的舊值', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $linker = wizard($user);
    $linker->dispatch('next', ['step' => 1, 'product' => 'core', 'category' => 'bug'], $user->id);
    $linker->dispatch('next', ['step' => 2, 'title' => '原本的主旨'], $user->id);

    // 走回第 1 步改產品線再往前 —— maxStep 已經是 3，所以 step=1 收得下
    $back = $linker->dispatch('next', [
        'step' => 1,
        'product' => 'mobile',
        'category' => 'feature',
    ], $user->id);

    expect($back->ok)->toBeTrue()
        // 往回走不會把進度降回去，確認頁還是解鎖的
        ->and($back->data)->toMatchArray(['step' => 2, 'maxStep' => 3]);

    $linker->dispatch('submit', [], $user->id);

    expect(Ticket::sole()->product->value)->toBe('mobile');
});

it('還沒走到最後一步就送出會回 conflict', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = wizard($user)->dispatch('submit', [], $user->id);

    expect($response->kind)->toBe(LinkerResponse::KIND_CONFLICT)
        ->and(Ticket::count())->toBe(0);
});

it('走完三步之後建立工單', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $linker = wizard($user);

    $first = $linker->dispatch('next', [
        'step' => 1,
        'product' => 'portal',
        'category' => 'question',
        'enable' => '1',
    ], $user->id);

    expect($first->data)->toMatchArray(['step' => 2, 'maxStep' => 2]);

    $second = $linker->dispatch('next', [
        'step' => 2,
        'title' => '登入後看不到我的單',
        'description' => '重現步驟：登入 → 進入工單列表 → 空白',
    ], $user->id);

    expect($second->data)->toMatchArray(['step' => 3, 'maxStep' => 3]);

    $done = $linker->dispatch('submit', [], $user->id);

    expect($done->ok)->toBeTrue();

    $ticket = Ticket::sole();

    expect($ticket->title)->toBe('登入後看不到我的單')
        ->and($ticket->product->value)->toBe('portal')
        ->and($ticket->category->value)->toBe('question')
        ->and($ticket->status)->toBe(IssueStatus::Open)
        ->and($ticket->user_id)->toBe($user->id)
        ->and($ticket->enable)->toBeTrue()
        // code 由 TicketObserver 在 creating 時給
        ->and($ticket->code)->toStartWith('TICKET-');

    // 送出後精靈回到第一步，同一個實例可以直接開下一張
    expect($done->data)->toMatchArray(['step' => 1, 'maxStep' => 1]);
});

/*
|--------------------------------------------------------------------------
| 本地版精靈（quickSubmit）
|--------------------------------------------------------------------------
| 步驟切換完全在客戶端，伺服器只看得到最後那一次送出。所以這裡要證明的是
| 「流程守衛沒有了，但資料守衛一樣硬」。
*/

it('本地版一次收下全部欄位就建立工單', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = wizard($user)->dispatch('quickSubmit', [
        'product' => 'integration',
        'category' => 'billing',
        'enable' => false,
        'title' => '對帳單金額對不上',
        'description' => '月結金額少了一筆',
    ], $user->id);

    expect($response->ok)->toBeTrue();

    $ticket = Ticket::sole();

    expect($ticket->product->value)->toBe('integration')
        ->and($ticket->category->value)->toBe('billing')
        ->and($ticket->title)->toBe('對帳單金額對不上')
        ->and($ticket->enable)->toBeFalse()
        ->and($ticket->status)->toBe(IssueStatus::Open);
});

it('本地版沒有流程守衛，但欄位一樣要過伺服器的規則', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    // 使用者可以在客戶端直接跳到第 3 步按送出 —— 伺服器攔的是資料不是順序
    $response = wizard($user)->dispatch('quickSubmit', [
        'product' => 'core',
        'category' => 'bug',
        'title' => '',
    ], $user->id);

    expect($response->kind)->toBe(LinkerResponse::KIND_VALIDATION)
        ->and($response->errors)->toHaveKey('title')
        ->and(Ticket::count())->toBe(0);
});

it('本地版驗證失敗時把使用者送回出問題的那一步', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = wizard($user)->dispatch('quickSubmit', [
        'product' => 'not-a-product',
        'category' => 'bug',
        'title' => '主旨有填',
    ], $user->id);

    $pipeline = collect($response->toArray()['pipeline']);

    /*
     * on 一定是 catch：整通呼叫失敗時 linker.js 只跑 catch / always。
     * 寫成 call/then 的話這一步永遠不會執行，錯誤訊息就畫在看不到的面板上。
     */
    $step = $pipeline->firstWhere('fn', 'state.set');

    expect($step['on'])->toBe('catch')
        ->and($step['args'])->toMatchArray([
            'scope' => 'ticketQuickWizard',
            'key' => 'step',
            'value' => 1,
        ]);
});

it('本地版送出成功會關掉自己那個視窗', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $pipeline = collect(wizard($user)->dispatch('quickSubmit', [
        'product' => 'core',
        'category' => 'bug',
        'title' => '標題',
    ], $user->id)->toArray()['pipeline']);

    expect($pipeline->firstWhere('fn', 'state.set')['args'])
        ->toMatchArray(['scope' => 'ticketList', 'key' => 'quickTicket', 'value' => false]);

    $wizardRender = $pipeline->first(fn (array $step) => $step['fn'] === 'render.fragment'
        && $step['args']['target'] === '#ticket-quick-wizard-host'
    );

    expect($wizardRender['args']['fresh'])->toBeTrue();
});

it('送出成功會關掉彈出視窗並重畫清單', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $linker = wizard($user);
    $linker->dispatch('next', ['step' => 1, 'product' => 'core', 'category' => 'bug'], $user->id);
    $linker->dispatch('next', ['step' => 2, 'title' => '標題'], $user->id);

    $pipeline = collect($linker->dispatch('submit', [], $user->id)->toArray()['pipeline']);

    // 關視窗是「寫一個客戶端狀態」，不是另一套機制
    expect($pipeline->firstWhere('fn', 'state.set')['args'])
        ->toMatchArray(['scope' => 'ticketList', 'key' => 'newTicket', 'value' => false]);

    $wizardRender = $pipeline->first(fn (array $step) => $step['fn'] === 'render.fragment'
        && $step['args']['target'] === '#ticket-wizard-host'
    );

    expect($wizardRender['args']['fresh'])->toBeTrue()
        ->and($pipeline->pluck('fn')->all())->toContain('render.fragment');
});

it('重新開始會強制重新掛載精靈', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $pipeline = collect(wizard($user)->dispatch('restart', [], $user->id)->toArray()['pipeline']);

    $wizardRender = $pipeline->first(fn (array $step) => $step['fn'] === 'render.fragment'
        && $step['args']['target'] === '#ticket-wizard-host'
    );

    expect($wizardRender['args']['fresh'])->toBeTrue();
});
