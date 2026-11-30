<?php

use App\Component\Breadcrumbs\BreadcrumbItem;
use App\Component\Breadcrumbs\Breadcrumbs;
use App\Component\Card\Card;
use App\Component\Navigation\Navigation;
use App\Component\Navigation\NavigationItem;
use Illuminate\Support\HtmlString;

it('renders semantic breadcrumbs and automatically marks the last item current', function () {
    $html = Breadcrumbs::make([
        BreadcrumbItem::make('home', '首頁')->url('/'),
        BreadcrumbItem::make('orders', '<訂單>')->url('/orders')->icon('menu'),
        BreadcrumbItem::make('detail', new HtmlString('<strong>訂單 #42</strong>')),
    ])->label('目前位置')->separator('›')->toHtml();

    expect($html)
        ->toContain('data-component="breadcrumbs"')
        ->toContain('<nav')
        ->toContain('aria-label="目前位置"')
        ->toContain('<ol class="cg-breadcrumbs__list">')
        ->toContain('href="/"')
        ->toContain('href="/orders"')
        ->toContain('data-icon="menu"')
        ->toContain('&lt;訂單&gt;')
        ->toContain('<strong>訂單 #42</strong>')
        ->toContain('aria-current="page"')
        ->and(substr_count($html, 'aria-current="page"'))->toBe(1)
        ->and(substr_count($html, 'aria-hidden="true"'))->toBeGreaterThanOrEqual(2);
});

it('preserves breadcrumb item attributes and evaluates definitions once', function () {
    $calls = ['label' => 0, 'url' => 0, 'current' => 0];

    $html = Breadcrumbs::make([
        BreadcrumbItem::make('parent', function () use (&$calls) {
            $calls['label']++;

            return '上層';
        })->url(function () use (&$calls) {
            $calls['url']++;

            return '/parent';
        })->attribute('data-track', 'parent'),
        BreadcrumbItem::make('current', '目前')->current(function () use (&$calls) {
            $calls['current']++;

            return true;
        }),
    ])->toHtml();

    expect($html)->toContain('data-track="parent"')
        ->and($calls)->toBe(['label' => 1, 'url' => 1, 'current' => 1]);
});

it('validates breadcrumb boundaries urls and current position', function () {
    expect(fn () => Breadcrumbs::make()->toHtml())
        ->toThrow(InvalidArgumentException::class, '至少需要一個')
        ->and(fn () => Breadcrumbs::make([Card::make('錯誤')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Breadcrumbs\\BreadcrumbItem')
        ->and(fn () => BreadcrumbItem::make('bad key', '錯誤'))
        ->toThrow(InvalidArgumentException::class, 'key 不合法')
        ->and(fn () => Breadcrumbs::make([
            BreadcrumbItem::make('unsafe', '危險')->url('javascript:alert(1)'),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, 'URL 不安全')
        ->and(fn () => Breadcrumbs::make([
            BreadcrumbItem::make('first', '第一')->current(),
            BreadcrumbItem::make('last', '最後'),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '必須是最後一項')
        ->and(fn () => Breadcrumbs::make([
            BreadcrumbItem::make('first', '第一')->current(),
            BreadcrumbItem::make('last', '最後')->current(),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '只能有一個 current');
});

it('renders recursive navigation and expands the current path', function () {
    $html = Navigation::make([
        NavigationItem::make('dashboard', '總覽')->url('/dashboard')->icon('menu'),
        NavigationItem::make('sales', '銷售')->badge('<3>')->children([
            NavigationItem::make('orders', '訂單')->description('管理所有訂單')->children([
                NavigationItem::make('pending', '待處理')->url('/orders/pending')->current(),
                NavigationItem::make('history', '歷史')->url('/orders/history'),
            ]),
        ]),
        NavigationItem::make('settings', '設定')->disabled(),
    ])->key('main-navigation')->label('後台導覽')->single()->toHtml();

    expect($html)
        ->toContain('data-component="navigation"')
        ->toContain('aria-label="後台導覽"')
        ->toContain('cg-navigation--vertical')
        ->toContain('data-navigation-level="1"')
        ->toContain('data-navigation-level="2"')
        ->toContain('data-navigation-level="3"')
        ->toContain('data-navigation-item="sales"')
        ->toMatch('/data-navigation-item="sales"[^>]*>\s*<details[^>]* open/')
        ->toMatch('/data-navigation-item="orders"[^>]*>\s*<details[^>]* open/')
        ->toContain('name="cg-nav-')
        ->toContain('href="/orders/pending"')
        ->toContain('aria-current="page"')
        ->toContain('aria-disabled="true"')
        ->toContain('&lt;3&gt;')
        ->toContain('管理所有訂單')
        ->toContain('data-icon="menu"');
});

it('supports horizontal navigation and trusted labels and badges', function () {
    $html = Navigation::make([
        NavigationItem::make('docs', new HtmlString('<strong>文件</strong>'))
            ->url('/docs')
            ->badge(new HtmlString('<span data-count>8</span>')),
    ])->orientation('horizontal')->toHtml();

    expect($html)
        ->toContain('cg-navigation--horizontal')
        ->toContain('<strong>文件</strong>')
        ->toContain('<span data-count>8</span>');
});

it('detects invalid navigation trees and semantics', function () {
    $cycle = NavigationItem::make('cycle', '循環');
    $cycle->push($cycle);

    $duplicateA = NavigationItem::make('a', 'A')->children([
        NavigationItem::make('same', '一'),
    ]);
    $duplicateB = NavigationItem::make('b', 'B')->children([
        NavigationItem::make('same', '二'),
    ]);

    expect(fn () => Navigation::make([$cycle])->toHtml())
        ->toThrow(InvalidArgumentException::class, '循環 item [cycle]')
        ->and(fn () => Navigation::make([$duplicateA, $duplicateB])->toHtml())
        ->toThrow(InvalidArgumentException::class, '重複 item key [same]')
        ->and(fn () => Navigation::make([Card::make('錯誤')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Navigation\\NavigationItem')
        ->and(fn () => Navigation::make()->orientation('diagonal'))
        ->toThrow(InvalidArgumentException::class, 'orientation')
        ->and(fn () => Navigation::make([
            NavigationItem::make('branch', '分組')->url('/branch')->children([
                NavigationItem::make('child', '子項'),
            ]),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '不可同時設定 URL')
        ->and(fn () => Navigation::make([
            NavigationItem::make('one', '一')->current(),
            NavigationItem::make('two', '二')->current(),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '只能有一個 current')
        ->and(fn () => Navigation::make([
            NavigationItem::make('unsafe', '危險')->url('data:text/html,bad'),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, 'URL 不安全');
});
