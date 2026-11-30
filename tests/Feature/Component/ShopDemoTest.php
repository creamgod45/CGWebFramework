<?php

use App\Demo\Shop\ShopDemoCatalog;
use App\Http\Controllers\RenderBladeController;
use App\Http\Controllers\ShopDemoFragmentController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

// 登入狀態下選單會問 policy；User 有 HasRoles，Spatie 的 Gate 會查 permissions 表。
uses(RefreshDatabase::class);

beforeEach(function () {
    config()->set('cg-components.showcase.enabled', true);
});

it('provides a filterable six-product storefront', function () {
    $catalog = app(ShopDemoCatalog::class);

    expect($catalog->all())->toHaveCount(6)
        ->and($catalog->all('work'))->toHaveCount(2)
        ->and($catalog->find('aurora-lamp')['price'])->toBe(6980);

    $this->get('/shop-demo')
        ->assertOk()
        ->assertSee('為日常留下一點餘裕')
        ->assertSee('Aurora 智慧光域燈')
        ->assertSee('Nook 閱讀休閒椅')
        ->assertSee('購物車 · 0');

    $this->get('/shop-demo?category=work')
        ->assertOk()
        ->assertSee('Arc 75 模組鍵盤')
        ->assertDontSee('Nook 閱讀休閒椅');
    $this->get('/shop-demo?category=unknown')->assertNotFound();
});

it('renders product detail and rejects missing products', function () {
    $this->get('/shop-demo/products/orbit-speaker')
        ->assertOk()
        ->assertSee('Orbit 360 空間音響')
        ->assertSee('40W')
        ->assertSee('加入購物車')
        ->assertSee('Linker 需要登入身分')
        ->assertSee('renderBlade 情境推薦')
        ->assertSee('data-render-name="App\\Http\\Controllers\\ShopDemoFragmentController"', false)
        ->assertSee('data-render-target="#shop-recommendations-orbit-speaker"', false)
        ->assertDontSee('data-linker="shopDemo"', false);

    $this->get('/shop-demo/products/missing')->assertNotFound();
});

it('mounts an authenticated Linker and updates scoped stock state', function () {
    $user = User::factory()->make(['id' => 90210]);
    $page = $this->actingAs($user)->get('/shop-demo/products/nook-chair')->assertOk();

    $page->assertSee('data-linker="shopDemo"', false)
        ->assertSee('data-linker-bind', false)
        ->assertSee('&quot;call&quot;:&quot;estimate&quot;', false)
        ->assertSee('data-state-text="inventoryMessage"', false)
        ->assertSee('data-render-blade-object="shop-linker-nook-chair"', false);

    preg_match('/data-linker-instance="([^"]+)"/', $page->getContent(), $matches);
    expect($matches[1] ?? null)->toBeString()->not->toBeEmpty();

    $this->withHeader('referer', route('shop-demo.product', 'nook-chair'))
        ->postJson(route('linker.call'), [
            'component' => 'shopDemo',
            'instance' => $matches[1],
            'method' => 'estimate',
            'rev' => 0,
            'args' => ['delivery_zone' => 'south', 'stock_quantity' => 3],
        ])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('data.available', false)
        ->assertJsonPath('data.inventoryMessage', '目前僅剩 2 件，無法一次供應 3 件。')
        ->assertJsonPath('pipeline.0.fn', 'ui.toast')
        ->assertJsonPath('rev', 1);
});

it('renders allowlisted recommendation fragments through renderBlade', function () {
    config()->set('app.render_blade', true);
    $this->withSession([RenderBladeController::key() => ['shop-demo-token']]);

    $response = $this->postJson(route('renderBlade'), [
        'name' => ShopDemoFragmentController::class,
        'method' => 'components',
        'target' => '#shop-recommendations-aurora-lamp',
        'params' => ['current' => 'aurora-lamp', 'intent' => 'unwind'],
        'url' => route('shop-demo.product', 'aurora-lamp'),
        'key' => 'shop-demo-token',
    ])->assertOk()
        ->assertJsonPath('target', '#shop-recommendations-aurora-lamp')
        ->assertJsonPath('name', ShopDemoFragmentController::class)
        ->assertJson(fn ($json) => $json
            ->whereType('key', 'string')
            ->whereType('fingerprint', 'string')
            ->whereType('html', 'string')
            ->etc()
        );

    expect($response->json('html'))
        ->toContain('放鬆生活')
        ->toContain('Orbit 360 空間音響')
        ->not->toContain('Aurora 智慧光域燈');
});

it('adds updates and removes cart items through POST actions', function () {
    $this->post('/shop-demo/cart/aurora-lamp/add', ['quantity' => 2])
        ->assertRedirect(route('shop-demo.cart'))
        ->assertSessionHas('shop_demo.cart.aurora-lamp', 2);

    $this->get('/shop-demo/cart')
        ->assertOk()
        ->assertSee('NT$ 13,960')
        ->assertSee('購物車 · 2');

    $this->post('/shop-demo/cart/aurora-lamp', ['action' => 'update', 'quantity' => 3])
        ->assertSessionHas('shop_demo.cart.aurora-lamp', 3);

    $this->post('/shop-demo/cart/aurora-lamp', ['action' => 'remove', 'quantity' => 3])
        ->assertSessionMissing('shop_demo.cart.aurora-lamp');
    $this->get('/shop-demo/cart')->assertSee('購物車是空的');
});

it('validates cart quantities and checkout fields', function () {
    $this->from('/shop-demo/products/aurora-lamp')
        ->post('/shop-demo/cart/aurora-lamp/add', ['quantity' => 11])
        ->assertRedirect('/shop-demo/products/aurora-lamp')
        ->assertSessionHasErrors('quantity');

    $this->get('/shop-demo/checkout')->assertRedirect(route('shop-demo.cart'));

    $this->withSession(['shop_demo.cart' => ['tide-bottle' => 1]])
        ->from('/shop-demo/checkout')
        ->post('/shop-demo/checkout', [])
        ->assertRedirect('/shop-demo/checkout')
        ->assertSessionHasErrors(['name', 'email', 'phone', 'address', 'delivery', 'payment', 'terms']);
});

it('completes a demo order and clears the cart without payment data', function () {
    $this->withSession(['shop_demo.cart' => ['aurora-lamp' => 1, 'tide-bottle' => 2]])
        ->post('/shop-demo/checkout', [
            'name' => 'Demo Shopper',
            'email' => 'shopper@example.test',
            'phone' => '0912345678',
            'address' => '台北市測試路 1 號',
            'delivery' => 'home',
            'payment' => 'demo-card',
            'terms' => '1',
        ])
        ->assertRedirect(route('shop-demo.complete'))
        ->assertSessionMissing('shop_demo.cart')
        ->assertSessionHas('shop_demo.last_order', fn (array $order): bool => str_starts_with($order['number'], 'DEMO-')
            && $order['total'] === 9540
            && ! array_key_exists('phone', $order['customer'])
        );

    $this->get('/shop-demo/complete')
        ->assertOk()
        ->assertSee('謝謝你的 Demo 訂購')
        ->assertSee('NT$ 9,540')
        ->assertSee('流程驗證成功');
});

it('keeps every shopping route behind the showcase boundary', function () {
    config()->set('cg-components.showcase.enabled', false);

    $this->get('/shop-demo')->assertNotFound();
    $this->get('/shop-demo/cart')->assertNotFound();
    $this->get('/shop-demo/products/aurora-lamp')->assertNotFound();
    $this->post('/shop-demo/cart/aurora-lamp/add', ['quantity' => 1])->assertNotFound();
});
