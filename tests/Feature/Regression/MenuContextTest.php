<?php

/*
 * 原 scripts/menu-context-check.php：MenuContext 由網址反解路由與 isActive 判斷。
 */

use App\Support\MenuContext;

afterEach(fn () => MenuContext::reset());

it('resolves the route and parameters from a URL', function (string $url, ?string $route, bool $customer, bool $profile, array $parameters) {
    MenuContext::fromUrl($url);

    expect(MenuContext::routeName())->toBe($route)
        ->and(MenuContext::is('customer.*'))->toBe($customer)
        ->and(MenuContext::is('profile.*'))->toBe($profile)
        ->and(MenuContext::parameters())->toBe($parameters);
})->with([
    ['http://127.0.0.1:8000/customer/index', 'customer.index', true, false, []],
    ['http://127.0.0.1:8000/customer/view/3', 'customer.view', true, false, ['customer' => '3']],
    ['/profile', 'profile.show', false, true, []],
    ['http://127.0.0.1:8000/file/index', 'file.index', false, false, []],
    ['http://127.0.0.1:8000/not-a-real-page', null, false, false, []],
]);

it('has no current route after reset', function () {
    MenuContext::fromUrl('/profile');
    MenuContext::reset();

    expect(MenuContext::routeName())->toBeNull();
});
