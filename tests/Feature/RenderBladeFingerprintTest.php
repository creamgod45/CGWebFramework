<?php

use App\Http\Controllers\RenderBladeController;
use App\Http\Controllers\TicketController;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| 片段指紋（ETag）
|--------------------------------------------------------------------------
| 內容沒變就不再送一次 HTML。省的是位元組與一次 DOM 覆蓋，不省渲染 ——
| 伺服器還是得先算出 HTML 才知道有沒有變。
|
| 指紋是伺服器發的不透明 token：客戶端不算 hash，只負責存與回送。
*/

beforeEach(function () {
    $this->user = User::factory()->create();

    Ticket::factory()->count(2)->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user);

    // 一次性 token 平常由 layout 的 meta 發出來，測試裡直接種進 session
    $this->withSession([RenderBladeController::key() => ['seed-token']]);
});

function renderFragment(string $key, array $extra = []): TestResponse
{
    return test()->postJson(route('renderBlade'), array_merge([
        'name' => TicketController::class,
        'method' => 'components',
        'target' => '#ticket-list-results',
        'params' => ['mode' => 'results'],
        'url' => route('ticket.index'),
        'key' => $key,
    ], $extra));
}

it('第一次會拿到 html 與指紋', function () {
    $response = renderFragment('seed-token')->assertOk();

    expect($response->json('html'))->toBeString()->not->toBeEmpty()
        ->and($response->json('fingerprint'))->toBeString()->not->toBeEmpty()
        ->and($response->json('unchanged'))->toBeNull();
});

it('內容沒變時第二次不送 html', function () {
    $first = renderFragment('seed-token')->assertOk();

    $second = renderFragment($first->json('key'), [
        'fingerprint' => $first->json('fingerprint'),
    ])->assertOk();

    expect($second->json('unchanged'))->toBeTrue()
        // 這是整個機制的重點：省的就是這一段字串
        ->and($second->json('html'))->toBeNull()
        // 指紋照樣回，前端不用自己記得上一個
        ->and($second->json('fingerprint'))->toBe($first->json('fingerprint'));
});

it('unchanged 也要發新的一次性 token', function () {
    /*
     * 這一次呼叫照樣消耗掉一個 token。不補的話前端手上那個已經用過的
     * 會被下一次帶出去，直接 419 —— 而且症狀跟指紋完全無關，很難查。
     */
    $first = renderFragment('seed-token')->assertOk();

    $second = renderFragment($first->json('key'), [
        'fingerprint' => $first->json('fingerprint'),
    ])->assertOk();

    expect($second->json('key'))->toBeString()->not->toBeEmpty()
        ->and($second->json('key'))->not->toBe($first->json('key'));

    // 新 token 真的能用
    renderFragment($second->json('key'))->assertOk();
});

it('指紋對不上就送完整內容', function () {
    $first = renderFragment('seed-token')->assertOk();

    $second = renderFragment($first->json('key'), [
        'fingerprint' => str_repeat('0', 32),
    ])->assertOk();

    expect($second->json('unchanged'))->toBeNull()
        ->and($second->json('html'))->toBe($first->json('html'));
});

it('內容變了就送新的，指紋也跟著變', function () {
    $first = renderFragment('seed-token')->assertOk();

    Ticket::factory()->create(['user_id' => $this->user->id, 'title' => '新的一張單']);

    $second = renderFragment($first->json('key'), [
        'fingerprint' => $first->json('fingerprint'),
    ])->assertOk();

    expect($second->json('unchanged'))->toBeNull()
        ->and($second->json('html'))->toContain('新的一張單')
        ->and($second->json('fingerprint'))->not->toBe($first->json('fingerprint'));
});

it('toast 不參與指紋', function () {
    /*
     * toast 每次都要長出一個新節點。回 unchanged 的話前端什麼都不做，
     * 等於通知不見了 —— 所以這個模式連指紋都不發。
     */
    $response = renderFragment('seed-token', ['method' => 'toast'])->assertOk();

    expect($response->json('fingerprint'))->toBeNull()
        ->and($response->json('html'))->toBeString();
});

it('kill switch 關掉之後完全不發指紋', function () {
    config(['app.render_blade_fingerprint' => false]);

    $response = renderFragment('seed-token')->assertOk();

    expect($response->json('fingerprint'))->toBeNull()
        ->and($response->json('html'))->toBeString();
});
