<?php

/**
 * 驗證 MenuContext 反解路由與 isActive 判斷。
 *
 *   docker exec filament-test-case php scripts/menu-context-check.php
 */

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Support\MenuContext;

$cases = [
    'http://127.0.0.1:8000/customer/index',
    'http://127.0.0.1:8000/customer/view/3',
    '/profile',
    'http://127.0.0.1:8000/file/index',
    'http://127.0.0.1:8000/not-a-real-page',
];

foreach ($cases as $url) {
    MenuContext::fromUrl($url);

    printf(
        "%-42s route=%-18s customer.*=%s profile.*=%s params=%s\n",
        $url,
        MenuContext::routeName() ?? '(null)',
        MenuContext::is('customer.*') ? 'Y' : 'n',
        MenuContext::is('profile.*') ? 'Y' : 'n',
        json_encode(MenuContext::parameters())
    );
}

MenuContext::reset();
echo "\nreset 後 routeName = ", var_export(MenuContext::routeName(), true), " （CLI 沒有當前路由，null 正確）\n";
