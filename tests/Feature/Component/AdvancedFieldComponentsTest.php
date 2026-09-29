<?php

use App\Component\ColorPicker\ColorPicker;
use App\Component\Rating\Rating;
use App\Component\Slider\Slider;
use App\Component\Toggle\Toggle;
use App\Schema\Form;

it('renders native accessible toggle switches with fallback values', function () {
    $html = Toggle::make('notifications', '接收通知')
        ->value('yes')
        ->uncheckedValue('no')
        ->checked()
        ->color('success')
        ->size('lg')
        ->inline()
        ->required()
        ->helperText('可以隨時關閉')
        ->toHtml();

    expect($html)
        ->toContain('data-component="toggle"')
        ->toContain('data-toggle')
        ->toContain('role="switch"')
        ->toMatch('/type="hidden"\s+name="notifications"\s+value="no"/')
        ->toContain('type="checkbox"')
        ->toContain('name="notifications"')
        ->toContain('value="yes"')
        ->toContain('checked=""')
        ->toContain('required=""')
        ->toContain('cg-toggle__track--success')
        ->toContain('cg-toggle__track--lg')
        ->toContain('<label class="cg-toggle__track')
        ->toContain('cg-toggle-field--inline')
        ->toContain('for="cg-field-notifications"')
        ->toContain('可以隨時關閉');
});

it('restores toggle old input and exposes readonly semantics', function () {
    session()->flashInput(['feature' => '0']);

    $html = Toggle::make('feature', '功能')
        ->checked()
        ->readOnly()
        ->toHtml();

    expect($html)
        ->not->toContain('checked=""')
        ->toContain('aria-readonly="true"')
        ->toContain('data-toggle-readonly');
});

it('validates toggle design tokens', function () {
    expect(fn () => Toggle::make('enabled')->color('purple'))
        ->toThrow(InvalidArgumentException::class, 'Toggle color')
        ->and(fn () => Toggle::make('enabled')->size('xl'))
        ->toThrow(InvalidArgumentException::class, 'Toggle size');
});

it('renders constrained sliders with value output and live bindings', function () {
    $html = Slider::make('volume', '音量')
        ->range(0, 200)
        ->step(5)
        ->value(75)
        ->unit('%', '音量 ')
        ->required()
        ->state('settings.volume')
        ->live('updateVolume', debounce: 150)
        ->toHtml();

    expect($html)
        ->toContain('data-component="slider"')
        ->toContain('data-slider')
        ->toContain('type="range"')
        ->toContain('name="volume"')
        ->toContain('min="0"')
        ->toContain('max="200"')
        ->toContain('step="5"')
        ->toContain('value="75"')
        ->toContain('style="--cg-slider-progress: 37.5%"')
        ->toContain('aria-valuetext="音量 75%"')
        ->toContain('data-slider-prefix="音量 "')
        ->toContain('data-slider-suffix="%"')
        ->toContain('<output')
        ->toContain('音量 75%')
        ->toContain('data-state-bind="settings.volume"')
        ->toContain('data-linker-bind=');
});

it('restores slider old values and supports readonly output-free mode', function () {
    session()->flashInput(['progress' => '40']);

    $html = Slider::make('progress')
        ->range(0, 50)
        ->value(10)
        ->showValue(false)
        ->readOnly()
        ->toHtml();

    expect($html)
        ->toContain('value="40"')
        ->toContain('data-slider-readonly')
        ->toContain('aria-readonly="true"')
        ->not->toContain('<output');
});

it('validates slider ranges steps and values', function () {
    expect(fn () => Slider::make('score')->range(10, 10))
        ->toThrow(InvalidArgumentException::class, 'min 必須小於 max')
        ->and(fn () => Slider::make('score')->step(0))
        ->toThrow(InvalidArgumentException::class, 'step 必須大於 0')
        ->and(fn () => Slider::make('score')->range(0, 10)->value(11)->toHtml())
        ->toThrow(InvalidArgumentException::class, '介於 min 與 max')
        ->and(fn () => Slider::make('score')->value(fn () => INF)->toHtml())
        ->toThrow(InvalidArgumentException::class, '有限數字');
});

it('renders native radio rating groups with clear and output controls', function () {
    $html = Rating::make('quality', '品質評分')
        ->max(7)
        ->value(4)
        ->clearable(label: '重新評分')
        ->required()
        ->state('review.quality')
        ->live('rate')
        ->toHtml();

    expect($html)
        ->toContain('<fieldset')
        ->toContain('data-component="rating"')
        ->toContain('data-rating-max="7"')
        ->toContain('<legend class="cg-field__label">')
        ->toContain('data-rating-input')
        ->and(substr_count($html, 'type="radio"'))->toBe(7)
        ->and(substr_count($html, 'is-filled'))->toBe(4)
        ->and($html)
        ->toMatch('/value="4"\s+checked(?:="")?/')
        ->toContain('aria-label="4 / 7"')
        ->toContain('4 / 7</output>')
        ->toContain('data-rating-clear')
        ->toContain('aria-label="重新評分"')
        ->toContain('data-state-bind="review.quality"')
        ->toContain('data-linker-bind=')
        ->not->toContain('data-rating-value');
});

it('restores rating values and submits readonly ratings exactly once', function () {
    session()->flashInput(['quality' => '2']);

    $html = Form::make([
        Rating::make('quality', '品質')->value(5)->readOnly(),
    ])->csrf(false)->toHtml();

    expect($html)
        ->toContain('aria-readonly="true"')
        ->toContain('type="hidden" name="quality" value="2"')
        ->toMatch('/type="radio"[^>]+value="2"[^>]+checked/')
        ->and(substr_count($html, 'name="quality"'))->toBe(6);
});

it('validates rating limits values and clear labels', function () {
    expect(fn () => Rating::make('score')->max(0))
        ->toThrow(InvalidArgumentException::class, 'max 必須介於 1 到 10')
        ->and(fn () => Rating::make('score')->max(5)->value(6)->toHtml())
        ->toThrow(InvalidArgumentException::class, '介於 1 與 max')
        ->and(fn () => Rating::make('score')->value(fn () => 1.5)->toHtml())
        ->toThrow(InvalidArgumentException::class, '必須是整數')
        ->and(fn () => Rating::make('score')->clearable(fn () => true, ' ')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'clear label')
        ->and(fn () => Rating::make('score')->toHtml())
        ->toThrow(InvalidArgumentException::class, '需要 label');
});

it('renders synchronized color pickers with normalized presets', function () {
    $html = ColorPicker::make('brand_color', '品牌色彩')
        ->value('#abc')
        ->presets(['#fff', '#112233', '#FFFFFF'])
        ->helperText('請選擇品牌主色')
        ->state('theme.color')
        ->live('previewColor', debounce: 100)
        ->toHtml();

    expect($html)
        ->toContain('data-component="color-picker"')
        ->toContain('data-color-picker')
        ->toContain('data-color-uppercase="true"')
        ->toContain('type="color"')
        ->toContain('name="brand_color"')
        ->toContain('type="hidden" name="brand_color" value="#AABBCC"')
        ->toContain('value="#AABBCC"')
        ->toContain('data-color-text')
        ->toContain('pattern="#[0-9A-Fa-f]{6}"')
        ->toContain('data-color-preset="#FFFFFF"')
        ->toContain('data-color-preset="#112233"')
        ->toContain('data-state-bind="theme.color"')
        ->toContain('data-linker-bind=')
        ->toContain('請選擇品牌主色');
});

it('supports lowercase and readonly color submission', function () {
    $html = ColorPicker::make('accent', '強調色')
        ->value('#ABCDEF')
        ->uppercase(false)
        ->showText(false)
        ->readOnly()
        ->toHtml();

    expect($html)
        ->toContain('data-color-uppercase="false"')
        ->toContain('value="#abcdef"')
        ->toContain('type="hidden" name="accent" value="#abcdef"')
        ->toContain('aria-readonly="true"')
        ->toContain('disabled=""')
        ->not->toContain('data-color-text');
});

it('restores and validates color values and presets', function () {
    session()->flashInput(['color' => '#123456']);

    expect(ColorPicker::make('color')->value('#ffffff')->toHtml())
        ->toContain('value="#123456"');

    session()->forget('_old_input');

    expect(fn () => ColorPicker::make('color')->value('red')->toHtml())
        ->toThrow(InvalidArgumentException::class, '#RGB 或 #RRGGBB')
        ->and(fn () => ColorPicker::make('color')->presets(['#fff', 'rgb(0,0,0)']))
        ->toThrow(InvalidArgumentException::class, 'preset 必須是 #RGB 或 #RRGGBB');
});
