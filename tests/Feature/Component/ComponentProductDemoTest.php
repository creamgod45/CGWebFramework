<?php

use App\Demo\ComponentProductDemo;

it('builds a complete product experience through the composition graph', function () {
    $cluster = app(ComponentProductDemo::class)->make('overview', '/component-product-demo');
    $html = $cluster->toHtml();

    expect($cluster->getPages())->toHaveCount(3)
        ->and($html)->toContain('data-cluster="luma-product"')
        ->toContain('data-active-page="overview"')
        ->toContain('data-component="header"')
        ->toContain('data-component="hero"')
        ->toContain('data-render-blade-object="aurora-product-overview"')
        ->toContain('Aurora Light 01')
        ->toContain('/images/demo/aurora-lamp.svg')
        ->toContain('data-modal="aurora-quick-buy"')
        ->toContain('/component-product-demo?page=details')
        ->toContain('/component-product-demo?page=buy');
});

it('renders the details and buy pages with data and form components', function () {
    $demo = app(ComponentProductDemo::class);
    $details = $demo->make('details', '/component-product-demo')->toHtml();
    $buy = $demo->make('buy', '/component-product-demo')->toHtml();

    expect($details)->toContain('Aurora 技術規格')
        ->toContain('data-component="accordion"')
        ->toContain('Matter over Wi-Fi')
        ->and($buy)->toContain('class="cg-schema cg-schema--form cg-product-purchase-form"')
        ->toContain('name="finish"')
        ->toContain('name="bundle"')
        ->toContain('data-render-blade-object="aurora-product-buy"')
        ->toContain('data-modal="aurora-cart"')
        ->toContain('Demo 安全邊界');
});

it('keeps the product demo behind the development showcase boundary', function () {
    config()->set('cg-components.showcase.enabled', false);
    $this->get('/component-product-demo')->assertNotFound();

    config()->set('cg-components.showcase.enabled', true);
    $this->get('/component-product-demo')
        ->assertOk()
        ->assertSee('讓光，跟著你的生活改變')
        ->assertSee('Aurora Light 01')
        ->assertDontSeeHtml('aria-label="Main navigation"');
    $this->get('/component-product-demo?page=details')->assertOk()->assertSee('核心規格');
    $this->get('/component-product-demo?page=buy')->assertOk()->assertSee('打造你的 Aurora');
    $this->get('/component-product-demo?page=missing')->assertNotFound();
});
