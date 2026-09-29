<?php

use App\Component\Accordion\Accordion;
use App\Component\Accordion\AccordionItem;
use App\Component\Badge\Badge;
use App\Component\Card\Card;
use App\Component\Tabs\Tab;
use App\Component\Tabs\Tabs;
use Illuminate\Support\HtmlString;

it('renders accessible tabs with one active panel and state isolation', function () {
    $html = Tabs::make([
        Tab::make('overview', '總覽')
            ->icon('info')
            ->content([Badge::make('啟用中')->color('success')]),
        Tab::make('activity', '活動')->content('<不可信內容>'),
        Tab::make('audit', '稽核')->disabled()->content('不可選'),
    ])->key('account-tabs')->active('activity')->label('帳號內容')->toHtml();

    expect($html)
        ->toContain('data-component="tabs"')
        ->toContain('data-render-blade-object="tabs-')
        ->toContain('data-render-allow="state:read state:write"')
        ->toContain('role="tablist"')
        ->toContain('aria-label="帳號內容"')
        ->toContain('aria-orientation="horizontal"')
        ->toContain('data-tabs-active="activity"')
        ->toMatch('/data-tab-value="activity"[^>]*aria-selected="true"[^>]*tabindex="0"/')
        ->toMatch('/data-tab-value="overview"[^>]*aria-selected="false"[^>]*tabindex="-1"/')
        ->toMatch('/data-tab-value="audit"[^>]*disabled/')
        ->toMatch('/data-tab-panel="overview"[^>]*hidden/')
        ->toMatch('/data-tab-panel="activity"[^>]*(?!hidden)>/')
        ->toContain('data-icon="info"')
        ->toContain('&lt;不可信內容&gt;');
});

it('supports vertical tabs manual activation and trusted content', function () {
    $html = Tabs::make([
        Tab::make('details', '明細')->content(new HtmlString('<strong data-trusted>內容</strong>')),
    ])->orientation('vertical')->activation('manual')->toHtml();

    expect($html)
        ->toContain('cg-tabs--vertical')
        ->toContain('aria-orientation="vertical"')
        ->toContain('data-tabs-activation="manual"')
        ->toContain('<strong data-trusted>內容</strong>');
});

it('evaluates tab definitions once per render', function () {
    $labelEvaluations = 0;
    $disabledEvaluations = 0;

    Tabs::make([
        Tab::make('stable', function () use (&$labelEvaluations) {
            $labelEvaluations++;

            return '穩定頁籤';
        })->disabled(function () use (&$disabledEvaluations) {
            $disabledEvaluations++;

            return false;
        }),
    ])->toHtml();

    expect($labelEvaluations)->toBe(1)
        ->and($disabledEvaluations)->toBe(1);
});

it('enforces tab item keys types and active selection', function () {
    expect(fn () => Tabs::make([Card::make('不是 Tab')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Tabs\\Tab')
        ->and(fn () => Tab::make('bad key', '錯誤'))
        ->toThrow(InvalidArgumentException::class, 'Tab key 不合法')
        ->and(fn () => Tabs::make([
            Tab::make('same', 'A'),
            Tab::make('same', 'B'),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '重複節點 key [same]')
        ->and(fn () => Tabs::make([Tab::make('first', '第一個')])->active('missing')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'active key [missing] 不存在')
        ->and(fn () => Tabs::make([Tab::make('locked', '鎖定')->disabled()])->active('locked')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'disabled tab')
        ->and(fn () => Tabs::make()->orientation('diagonal'))
        ->toThrow(InvalidArgumentException::class, 'orientation')
        ->and(fn () => Tabs::make()->activation('hover'))
        ->toThrow(InvalidArgumentException::class, 'activation');
});

it('renders native accessible accordion disclosures', function () {
    $html = Accordion::make([
        AccordionItem::make('shipping', '配送資訊')
            ->icon('info')
            ->content(Card::make('地址'))
            ->open(),
        AccordionItem::make('billing', '<付款資訊>')
            ->content('信用卡'),
    ])->key('order-sections')->label('訂單區段')->toHtml();

    expect($html)
        ->toContain('data-component="accordion"')
        ->toContain('role="group"')
        ->toContain('aria-label="訂單區段"')
        ->toContain('data-accordion-item="shipping"')
        ->toMatch('/<details[^>]*data-accordion-item="shipping"[^>]*open/')
        ->toContain('<summary')
        ->toContain('aria-controls=')
        ->toContain('role="region"')
        ->toContain('data-icon="info"')
        ->toContain('data-component="card"')
        ->toContain('&lt;付款資訊&gt;');
});

it('uses the native details name contract for single-open accordions', function () {
    $html = Accordion::make([
        AccordionItem::make('one', '一')->open(),
        AccordionItem::make('two', '二')->open(),
        AccordionItem::make('three', '三'),
    ])->single()->toHtml();

    preg_match_all('/<details\b[^>]*>/', $html, $details);

    expect($details[0])->toHaveCount(3)
        ->and(array_filter($details[0], static fn (string $tag): bool => str_contains($tag, ' open')))
        ->toHaveCount(1)
        ->and(array_filter($details[0], static fn (string $tag): bool => str_contains($tag, ' name=')))
        ->toHaveCount(3);
});

it('enforces accordion item boundaries and valid accessible labels', function () {
    expect(fn () => Accordion::make([Tab::make('tab', '不是 AccordionItem')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Accordion\\AccordionItem')
        ->and(fn () => AccordionItem::make('bad key', '錯誤'))
        ->toThrow(InvalidArgumentException::class, 'AccordionItem key 不合法')
        ->and(fn () => Accordion::make([
            AccordionItem::make('same', 'A'),
            AccordionItem::make('same', 'B'),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '重複節點 key [same]')
        ->and(fn () => Accordion::make()->label('  '))
        ->toThrow(InvalidArgumentException::class, 'label 不可為空');
});
