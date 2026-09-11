<?php

use App\Component\DateInput\DateInput;
use App\Component\DatePicker\DatePicker;
use App\Component\RichTextEditor\RichTextEditor;
use App\Schema\Form;

it('renders native date inputs with range state and live bindings', function () {
    $html = DateInput::make('starts_at', '開始時間')
        ->mode('datetime-local')
        ->value('2026-09-09T10:30')
        ->min('2026-09-01T00:00')
        ->max('2026-09-30T23:59')
        ->step(900)
        ->autocomplete('off')
        ->required()
        ->state('schedule.startsAt')
        ->live('updateStart')
        ->toHtml();

    expect($html)
        ->toContain('data-component="date-input"')
        ->toContain('type="datetime-local"')
        ->toContain('name="starts_at"')
        ->toContain('value="2026-09-09T10:30"')
        ->toContain('min="2026-09-01T00:00"')
        ->toContain('max="2026-09-30T23:59"')
        ->toContain('step="900"')
        ->toContain('required=""')
        ->toContain('data-state-bind="schedule.startsAt"')
        ->toContain('data-linker-bind=')
        ->toContain('&quot;on&quot;:&quot;change&quot;');
});

it('restores and validates each native date input mode', function () {
    session()->flashInput(['birthday' => '2028-02-29']);

    expect(DateInput::make('birthday')->value('2026-01-01')->toHtml())
        ->toContain('value="2028-02-29"')
        ->and(DateInput::make('meeting')->mode('time')->value('23:59:30')->toHtml())
        ->toContain('type="time"')
        ->and(DateInput::make('billing_month')->mode('month')->value('2026-09')->toHtml())
        ->toContain('type="month"')
        ->and(DateInput::make('sprint')->mode('week')->value('2026-W37')->toHtml())
        ->toContain('type="week"')
        ->and(fn () => DateInput::make('date')->value('2027-02-29')->toHtml())
        ->toThrow(InvalidArgumentException::class, '不符合 date 格式')
        ->and(fn () => DateInput::make('week')->mode('week')->value('2026-W99')->toHtml())
        ->toThrow(InvalidArgumentException::class, '不符合 week 格式')
        ->and(fn () => DateInput::make('date')->min('2026-12-01')->max('2026-01-01')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'min 不可晚於 max')
        ->and(fn () => DateInput::make('date')->min('2026-01-01')->max('2026-01-31')->value('2026-02-01')->toHtml())
        ->toThrow(InvalidArgumentException::class, '介於 min 與 max')
        ->and(fn () => DateInput::make('date')->step(0))
        ->toThrow(InvalidArgumentException::class, 'step 必須是正數');
});

it('renders date pickers as native fallbacks with calendar enhancement hooks', function () {
    $html = DatePicker::make('birthday', '生日')
        ->value('2026-09-09')
        ->min('2000-01-01')
        ->max('2030-12-31')
        ->displayFormat('d/m/Y')
        ->weekStartsOn(0)
        ->placeholder('請選日期')
        ->required()
        ->state('profile.birthday')
        ->live('updateBirthday')
        ->helperText('使用當地日期')
        ->toHtml();

    expect($html)
        ->toContain('data-date-picker')
        ->toContain('data-date-picker-format="d/m/Y"')
        ->toContain('data-date-picker-week-start="0"')
        ->toContain('data-date-picker-month="2026-09"')
        ->toContain('data-date-picker-placeholder="請選日期"')
        ->toContain('type="date"')
        ->toContain('data-component="date-picker"')
        ->toContain('name="birthday"')
        ->toContain('value="2026-09-09"')
        ->toContain('data-state-bind="profile.birthday"')
        ->toContain('data-linker-bind=')
        ->toContain('data-date-picker-trigger')
        ->toContain('aria-haspopup="dialog"')
        ->toContain('09/09/2026')
        ->toContain('data-date-picker-calendar')
        ->toContain('role="grid"')
        ->toContain('data-date-picker-clear')
        ->toContain('使用當地日期');
});

it('restores date picker old input and validates its date contract', function () {
    session()->flashInput(['delivery' => '2026-10-08']);

    expect(DatePicker::make('delivery')->value('2026-09-01')->toHtml())
        ->toContain('value="2026-10-08"')
        ->and(fn () => DatePicker::make('date')->value('2026-02-30')->toHtml())
        ->toThrow(InvalidArgumentException::class, '有效的 Y-m-d')
        ->and(fn () => DatePicker::make('date')->min('2026-12-01')->max('2026-01-01')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'min 不可晚於 max')
        ->and(fn () => DatePicker::make('date')->min('2026-01-01')->value('2025-12-31')->toHtml())
        ->toThrow(InvalidArgumentException::class, '介於 min 與 max')
        ->and(fn () => DatePicker::make('date')->displayFormat('j F Y'))
        ->toThrow(InvalidArgumentException::class, 'displayFormat 不受支援')
        ->and(fn () => DatePicker::make('date')->weekStartsOn(2))
        ->toThrow(InvalidArgumentException::class, '只接受 0')
        ->and(DatePicker::make('date')->clearable(false)->readOnly()->toHtml())
        ->toContain('data-date-picker-readonly="true"')
        ->not->toContain('data-date-picker-clear');
});

it('sanitizes rich text before rendering or restoring it', function () {
    $html = RichTextEditor::make('body', '內容')
        ->value('<p onclick="alert(1)">安全<strong>文字</strong><script>alert(2)</script></p><a href="javascript:alert(3)">連結</a>')
        ->toHtml();

    expect($html)
        ->toContain('data-component="rich-text-editor"')
        ->toContain('<p>安全<strong>文字</strong></p>')
        ->toContain('<a rel="noopener noreferrer">連結</a>')
        ->not->toContain('onclick')
        ->not->toContain('<script')
        ->not->toContain('javascript:')
        ->toContain('name="body"')
        ->toContain('&lt;p&gt;安全&lt;strong&gt;文字&lt;/strong&gt;&lt;/p&gt;');

    session()->flashInput(['body' => '<h2>舊內容</h2><img src=x onerror=bad()>']);

    expect(RichTextEditor::make('body')->value('<p>新內容</p>')->toHtml())
        ->toContain('<h2>舊內容</h2>')
        ->not->toContain('<img')
        ->not->toContain('onerror');
});

it('renders configured rich text tools and canonical field bindings', function () {
    $html = Form::make([
        RichTextEditor::make('article.body', '文章內容')
            ->value('<p>Hello</p>')
            ->tools(['bold', 'italic', 'bulletList'])
            ->height('lg')
            ->maxLength(500)
            ->placeholder('開始撰寫')
            ->required()
            ->state('article.body')
            ->live('preview', debounce: 200),
    ])->csrf(false)->toHtml();

    expect($html)
        ->toContain('data-rich-text-editor')
        ->toContain('data-rich-text-maxlength="500"')
        ->toContain('cg-rich-text-editor--lg')
        ->toContain('role="toolbar"')
        ->and(substr_count($html, 'data-rich-text-command='))->toBe(3)
        ->and($html)
        ->toContain('data-rich-text-command="bold"')
        ->toContain('data-rich-text-command="bulletList"')
        ->toContain('contenteditable="true"')
        ->toContain('aria-required="true"')
        ->toContain('data-placeholder="開始撰寫"')
        ->toContain('data-state-bind="article.body"')
        ->toContain('data-linker-bind=')
        ->toContain('data-rich-text-count');
});

it('supports readonly rich text submission and validates editor options', function () {
    $html = RichTextEditor::make('terms', '條款')
        ->value('<p>唯讀內容</p>')
        ->readOnly()
        ->toHtml();

    expect($html)
        ->toContain('data-rich-text-readonly="true"')
        ->toContain('contenteditable="false"')
        ->toContain('aria-readonly="true"')
        ->toContain('readonly')
        ->not->toContain('role="toolbar"')
        ->and(fn () => RichTextEditor::make('body')->value(fn () => ['bad'])->toHtml())
        ->toThrow(InvalidArgumentException::class, 'value 必須是字串')
        ->and(fn () => RichTextEditor::make('body')->tools(['bold', 'script']))
        ->toThrow(InvalidArgumentException::class, 'tool 不受支援')
        ->and(fn () => RichTextEditor::make('body')->height('xl'))
        ->toThrow(InvalidArgumentException::class, 'height 只接受')
        ->and(fn () => RichTextEditor::make('body')->maxLength(0))
        ->toThrow(InvalidArgumentException::class, '介於 1 到 100000');
});

it('exposes the same sanitizer for persistence boundaries', function () {
    $sanitized = RichTextEditor::sanitize(
        '<h3 style="color:red">Title</h3><a href="/docs" onclick="bad()">Docs</a><iframe src="https://evil.test"></iframe>',
    );

    expect($sanitized)
        ->toContain('<h3>Title</h3>')
        ->toContain('<a href="/docs" rel="noopener noreferrer">Docs</a>')
        ->not->toContain('style=')
        ->not->toContain('onclick')
        ->not->toContain('iframe');
});
