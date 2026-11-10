<?php

use App\Http\Controllers\RenderBladeController;
use App\Support\SiteEndpoints;
use App\Http\Controllers\WarehouseController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| 上一頁還原的頁面換新 render token
|--------------------------------------------------------------------------
| cache 還原的 HTML 帶著第一次載入就用掉的 token；前端先打
| /render-blade/token 換新的，再跑 @renderAuto。
*/

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

function renderDashboard(string $key): TestResponse
{
    return test()->postJson(route('renderBlade'), [
        'name' => WarehouseController::class,
        'method' => 'components',
        'target' => '#warehouse-dashboard',
        'params' => ['mode' => 'dashboard'],
        'url' => route('warehouse.index'),
        'key' => $key,
    ]);
}

it('exposes the refresh endpoint to the page', function () {
    $this->get(route('warehouse.index'))
        ->assertOk()
        ->assertSee('data-cg-endpoints="'.SiteEndpoints::metaName().'"', false)
        ->assertSee('name="'.SiteEndpoints::metaName().'"', false)
        ->assertDontSee('render-token-url', false);
});

it('replays the back-button failure and recovers with a fresh token', function () {
    $this->withSession([RenderBladeController::key() => ['first-load-token']]);

    // 第一次載入：@renderAuto 用掉了 meta 上的 token
    renderDashboard('first-load-token')->assertOk();

    // 上一頁：cache 裡的舊 HTML 帶著同一個 token 再來一次
    renderDashboard('first-load-token')->assertUnprocessable()->assertJsonValidationErrors('key');

    // renderToken.js 先換一個新的，再出門
    $fresh = $this->postJson(route('renderBlade.token'))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->json('key');

    expect($fresh)->toBeString()->toHaveLength(64);

    renderDashboard($fresh)->assertOk();
});

it('keeps tokens single-use after a refresh', function () {
    $fresh = $this->postJson(route('renderBlade.token'))->json('key');

    renderDashboard($fresh)->assertOk();
    renderDashboard($fresh)->assertUnprocessable();
});

it('is unavailable when render-blade is switched off', function () {
    config(['app.render_blade' => false]);

    $this->postJson(route('renderBlade.token'))->assertNotFound();
});
