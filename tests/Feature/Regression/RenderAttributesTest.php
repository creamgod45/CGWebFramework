<?php

/*
 * 原 scripts/render-attributes-check.php：Blade directive 產生的屬性。
 */

use App\Http\Controllers\CustomerController;
use App\Http\Controllers\LocaleController;
use App\Support\RenderAttributes;

it('renders directive attributes exactly', function (Closure $build, string $expected) {
    expect((string) $build())->toBe($expected);
})->with([
    '@renderObject' => [
        fn () => RenderAttributes::object('customerPanel', ['render', 'state:read', 'state:write']),
        'data-render-blade-object="customerPanel" data-render-allow="render state:read state:write"',
    ],
    '@renderObject 預設' => [
        fn () => RenderAttributes::object('customerPanel'),
        'data-render-blade-object="customerPanel" data-render-allow="render"',
    ],
    '@renderBlade' => [
        fn () => RenderAttributes::render(CustomerController::class, 'page', ['id' => 3]),
        'data-cg-event="renderBlade" data-render-name="App\Http\Controllers\CustomerController" data-render-method="page" data-param-id="3"',
    ],
    '@renderAuto' => [
        fn () => RenderAttributes::auto(CustomerController::class, 'components', ['id' => 3, 'mode' => 'detail']),
        'data-render-auto="" data-render-name="App\Http\Controllers\CustomerController" data-render-method="components" data-param-id="3" data-param-mode="detail"',
    ],
    '@cgEvent 基本' => [
        fn () => RenderAttributes::on('customerEdit', ['params' => ['id' => 7]]),
        'data-cg-event="customerEdit" data-param-id="7"',
    ],
    '@cgEvent 多屬性（逃逸）' => [
        fn () => RenderAttributes::on('customerDelete', [
            'name' => '王小明 <script>',
            'notify-target' => '#customer-form-host',
            'url' => '/customer/delete/7',
        ]),
        'data-cg-event="customerDelete" data-name="王小明 &lt;script&gt;" data-notify-target="#customer-form-host" data-url="/customer/delete/7"',
    ],
    '@cgEvent on=change' => [
        fn () => RenderAttributes::on('selectLanguage', ['on' => 'change']),
        'data-cg-event="selectLanguage" data-cg-on="change"',
    ],
]);

it('rejects unknown @renderObject actions on the server instead of in the browser console', function () {
    expect(fn () => RenderAttributes::object('customerPanel', ['render', 'state:writable']))
        ->toThrow(InvalidArgumentException::class, 'state:writable');
});

it('rejects controllers that are not on the render-blade whitelist', function () {
    // 原腳本用 ProfileController，它後來已正式加入 CanRenderCallSafely；改用沒有 trait 的 controller
    expect(fn () => RenderAttributes::render(LocaleController::class))->toThrow(InvalidArgumentException::class);
});
