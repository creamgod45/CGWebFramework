<?php

use App\Component\Button\Button;
use App\Component\Card\Card;
use App\Component\Popover\Popover;
use App\Component\Tooltip\Tooltip;
use Illuminate\Support\HtmlString;

it('renders escaped accessible tooltips without disclosure semantics', function () {
    $html = Tooltip::make(
        Button::make('說明')->attribute('aria-describedby', 'existing-help'),
        '<strong>只顯示說明</strong>',
    )
        ->id('account-help')
        ->placement('right')
        ->delay(500)
        ->offset(12)
        ->toHtml();

    expect($html)
        ->toContain('data-component="tooltip"')
        ->toContain('data-floating="tooltip"')
        ->toContain('data-floating-placement="right"')
        ->toContain('data-floating-delay="500"')
        ->toContain('data-floating-offset="12"')
        ->toContain('aria-describedby="existing-help account-help"')
        ->toContain('data-floating-trigger')
        ->toContain('id="account-help"')
        ->toContain('role="tooltip"')
        ->toContain('data-floating-panel hidden')
        ->toContain('&lt;strong&gt;只顯示說明&lt;/strong&gt;')
        ->not->toContain('<strong>只顯示說明</strong>')
        ->not->toContain('aria-expanded=');
});

it('evaluates tooltip content once and keeps id references unique', function () {
    $calls = 0;
    $tooltip = Tooltip::make(Button::make('說明'), function () use (&$calls) {
        $calls++;

        return '帳號說明';
    })->id('account-tip');

    $first = $tooltip->toHtml();
    $second = $tooltip->toHtml();

    expect($calls)->toBe(2)
        ->and($first)->toContain('aria-describedby="account-tip"')
        ->and($second)->toContain('aria-describedby="account-tip"')
        ->not->toContain('account-tip account-tip');
});

it('renders state-backed popovers with block content and accessible titles', function () {
    $html = Popover::make(Button::make('篩選'), [
        Card::make('進階條件')->description('依狀態與日期篩選'),
        '<span>不可信字串</span>',
    ])
        ->key('filters')
        ->id('filter-popover')
        ->title('篩選條件')
        ->placement('bottom', 'end')
        ->width('lg')
        ->offset(10)
        ->stateKey('filtersOpen')
        ->open()
        ->toHtml();

    expect($html)
        ->toContain('<div class="cg-floating-root cg-popover-root"')
        ->toContain('data-component="popover"')
        ->toContain('data-floating="popover"')
        ->toContain('data-floating-placement="bottom"')
        ->toContain('data-floating-align="end"')
        ->toContain('data-floating-offset="10"')
        ->toContain('data-floating-state="filtersOpen"')
        ->toContain('data-floating-open="true"')
        ->toContain('data-render-blade-object="popover-')
        ->toContain('data-render-allow="state:read state:write"')
        ->toContain('aria-haspopup="dialog"')
        ->toContain('aria-controls="filter-popover"')
        ->toContain('aria-expanded="true"')
        ->toContain('class="cg-popover cg-popover--lg"')
        ->toContain('id="filter-popover"')
        ->toContain('role="dialog"')
        ->toContain('aria-labelledby="filter-popover-title"')
        ->toContain('id="filter-popover-title"')
        ->toContain('data-component="card"')
        ->toContain('&lt;span&gt;不可信字串&lt;/span&gt;')
        ->toContain('data-floating-close')
        ->not->toContain('data-floating-panel tabindex="-1" hidden');
});

it('supports label-only non-dismissible popovers and trusted content', function () {
    $html = Popover::make(
        Button::make('快捷鍵'),
        new HtmlString('<kbd data-trusted>⌘ K</kbd>'),
    )
        ->id('shortcut-help')
        ->label('鍵盤快捷鍵')
        ->dismissible(false)
        ->toHtml();

    expect($html)
        ->toContain('aria-label="鍵盤快捷鍵"')
        ->toContain('aria-expanded="false"')
        ->toContain('data-floating-panel tabindex="-1"')
        ->toContain('hidden')
        ->toContain('<kbd data-trusted>⌘ K</kbd>')
        ->not->toContain('aria-labelledby=')
        ->not->toContain('data-floating-close');
});

it('validates floating component configuration and closure results', function () {
    expect(fn () => Tooltip::make(Button::make('說明'), '內容')->id('bad id'))
        ->toThrow(InvalidArgumentException::class, 'Tooltip id')
        ->and(fn () => Tooltip::make(Button::make('說明'), '內容')->placement('center'))
        ->toThrow(InvalidArgumentException::class, 'Tooltip placement')
        ->and(fn () => Tooltip::make(Button::make('說明'), '內容')->delay(5001))
        ->toThrow(InvalidArgumentException::class, 'Tooltip delay')
        ->and(fn () => Tooltip::make(Button::make('說明'), '內容')->offset(-1))
        ->toThrow(InvalidArgumentException::class, 'Tooltip offset')
        ->and(fn () => Tooltip::make(Button::make('說明'), fn () => 123)->toHtml())
        ->toThrow(InvalidArgumentException::class, 'Tooltip content Closure')
        ->and(fn () => Popover::make(Button::make('開啟'))->toHtml())
        ->toThrow(InvalidArgumentException::class, '需要 title 或 accessible label')
        ->and(fn () => Popover::make(Button::make('開啟'))->label('  '))
        ->toThrow(InvalidArgumentException::class, 'accessible label')
        ->and(fn () => Popover::make(Button::make('開啟'))->title('標題')->placement('center'))
        ->toThrow(InvalidArgumentException::class, 'Popover placement')
        ->and(fn () => Popover::make(Button::make('開啟'))->title('標題')->placement('top', 'around'))
        ->toThrow(InvalidArgumentException::class, 'Popover align')
        ->and(fn () => Popover::make(Button::make('開啟'))->title('標題')->width('xl'))
        ->toThrow(InvalidArgumentException::class, 'Popover width')
        ->and(fn () => Popover::make(Button::make('開啟'))->title('標題')->offset(65))
        ->toThrow(InvalidArgumentException::class, 'Popover offset')
        ->and(fn () => Popover::make(Button::make('開啟'))->title('標題')->stateKey('bad key'))
        ->toThrow(InvalidArgumentException::class, 'state key')
        ->and(fn () => Popover::make(Button::make('開啟'))->title(fn () => 123)->toHtml())
        ->toThrow(InvalidArgumentException::class, 'Popover title Closure');
});
