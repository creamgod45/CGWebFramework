<?php

/**
 * 驗證 Blade directive 的輸出。
 *
 *   docker exec filament-test-case php scripts/render-attributes-check.php
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Http\Controllers\CustomerController;
use App\Support\RenderAttributes;

$cases = [
    '@renderObject' => RenderAttributes::object('customerPanel', ['render', 'state:read', 'state:write']),
    '@renderObject 預設' => RenderAttributes::object('customerPanel'),
    '@renderBlade' => RenderAttributes::render(CustomerController::class, 'page', ['id' => 3]),
    '@renderAuto' => RenderAttributes::auto(CustomerController::class, 'components', ['id' => 3, 'mode' => 'detail']),
    '@cgEvent 基本' => RenderAttributes::on('customerEdit', ['params' => ['id' => 7]]),
    '@cgEvent 多屬性' => RenderAttributes::on('customerDelete', [
        'name' => '王小明 <script>',
        'notify-target' => '#customer-form-host',
        'url' => '/customer/delete/7',
    ]),
    '@cgEvent on=change' => RenderAttributes::on('selectLanguage', ['on' => 'change']),
];

foreach ($cases as $label => $html) {
    echo str_pad($label, 20), ' => ', $html, PHP_EOL;
}

// 動作打錯字要在伺服器端就炸，不能等到瀏覽器 console
try {
    RenderAttributes::object('customerPanel', ['render', 'state:writable']);
    echo PHP_EOL, '動作白名單 => 沒有擋下（預期要丟例外）', PHP_EOL;
} catch (InvalidArgumentException $e) {
    echo PHP_EOL, '動作白名單 => 正確擋下：', $e->getMessage(), PHP_EOL;
}

// 白名單檢查：沒有 CanRenderCallSafely 的 controller 應該在開發期就丟例外
try {
    RenderAttributes::render(App\Http\Controllers\ProfileController::class);
    echo PHP_EOL, '白名單檢查 => 沒有擋下（預期要丟例外）', PHP_EOL;
} catch (InvalidArgumentException $e) {
    echo PHP_EOL, '白名單檢查 => 正確擋下：', $e->getMessage(), PHP_EOL;
}
