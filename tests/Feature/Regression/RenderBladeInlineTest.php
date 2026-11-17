<?php

/*
 * 原 scripts/render-blade-inline-check.php。兩件事壞掉的症狀都不明顯：
 *   1. @renderInline 失效只會多一次請求（畫面正常）
 *   2. token 池退回單值只有在併發、多分頁時才炸
 */

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\RenderBladeController;
use App\Models\User;
use App\Support\RenderAttributes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Session;

uses(RefreshDatabase::class);

it('registers @renderInline and keeps its controller whitelist', function () {
    expect(Blade::getCustomDirectives())->toHaveKey('renderInline')
        ->and(method_exists(RenderAttributes::class, 'inline'))->toBeTrue()
        // inline 不經過 ViewControllerCallableRule，白名單必須自己擋
        ->and(fn () => RenderAttributes::inline(LocaleController::class))->toThrow(InvalidArgumentException::class);
});

it('renders page fragments inline instead of with a second request', function (string $path) {
    $blade = regressionSource($path);

    expect($blade)->toContain('@renderInline(')
        // 註解裡會提到 @renderAuto，要看的是有沒有真的用它產生屬性
        ->and(preg_match('/^\s*@renderAuto\(/m', $blade))->toBe(0);
})->with([
    'customer' => 'resources/views/partials/customer/page.blade.php',
    'file' => 'resources/views/partials/file/page.blade.php',
]);

it('delivers the customer detail in the first response', function () {
    $user = User::factory()->create();
    $customer = regressionCustomer($user, ['name' => '王小明']);

    $this->actingAs($user);
    regressionRenderContext();

    $page = app(CustomerController::class)
        ->renderCallSafely(['id' => (string) $customer->id, 'mode' => 'page'], 'page')
        ->render();

    expect($page)->not->toContain('data-render-auto')
        ->toContain('customer-detail')
        ->toContain(e($customer->name));
});

describe('render-blade token pool', function () {
    beforeEach(function () {
        regressionRenderContext();
        Session::forget(RenderBladeController::key());
    });

    it('keeps tokens from several tabs valid at once and each usable only once', function () {
        $a = RenderBladeController::issue();
        $b = RenderBladeController::issue();

        expect(RenderBladeController::validateValue($a))->toBeTrue()
            ->and(RenderBladeController::validateValue($b))->toBeTrue()
            ->and(RenderBladeController::consume($a))->toBeTrue()
            ->and(RenderBladeController::validateValue($b))->toBeTrue()
            ->and(RenderBladeController::consume($a))->toBeFalse();
    });

    it('rejects values it never issued', function () {
        expect(RenderBladeController::validateValue(str_repeat('z', 64)))->toBeFalse()
            ->and(RenderBladeController::validateValue(''))->toBeFalse()
            ->and(RenderBladeController::validateValue(null))->toBeFalse();
    });

    it('caps the pool and evicts the oldest tokens', function () {
        $issued = array_map(fn () => RenderBladeController::issue(), range(1, 40));
        $pool = Session::get(RenderBladeController::key());

        expect($pool)->toBeArray()
            ->and(count($pool))->toBeLessThanOrEqual(16)
            ->and(RenderBladeController::validateValue(end($issued)))->toBeTrue()
            ->and(RenderBladeController::validateValue($issued[0]))->toBeFalse();
    });

    it('accepts the single-string session format from older versions', function () {
        Session::put(RenderBladeController::key(), 'legacy-single-token-value');

        expect(RenderBladeController::validateValue('legacy-single-token-value'))->toBeTrue();
    });
});
