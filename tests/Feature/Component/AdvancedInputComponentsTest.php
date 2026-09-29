<?php

use App\Component\Combobox\Combobox;
use App\Component\Combobox\ComboboxOption;
use App\Component\SearchInput\SearchInput;
use App\Schema\Form;

it('renders search fields with clear and native submit actions', function () {
    $html = SearchInput::make('query', '搜尋訂單')
        ->value('CG-42')
        ->placeholder('輸入編號或客戶')
        ->autocomplete('off')
        ->minLength(2)
        ->maxLength(80)
        ->clearable(label: '清除關鍵字')
        ->submitButton('搜尋')
        ->helperText('至少輸入兩個字')
        ->toHtml();

    expect($html)
        ->toContain('data-component="search-input"')
        ->toContain('data-search-input')
        ->toContain('type="search"')
        ->toContain('name="query"')
        ->toContain('value="CG-42"')
        ->toContain('placeholder="輸入編號或客戶"')
        ->toContain('minlength="2"')
        ->toContain('maxlength="80"')
        ->toContain('data-search-clear')
        ->toContain('aria-label="清除關鍵字"')
        ->toContain('type="submit"')
        ->toContain('data-icon="search"')
        ->toContain('至少輸入兩個字');
});

it('supports old search values and optional controls', function () {
    session()->flashInput(['query' => '<舊搜尋>']);

    $html = SearchInput::make('query')
        ->value('新搜尋')
        ->clearable(false)
        ->submitButton(null)
        ->toHtml();

    expect($html)
        ->toContain('value="&lt;舊搜尋&gt;"')
        ->not->toContain('data-search-clear')
        ->not->toContain('type="submit"');
});

it('validates search-specific configuration', function () {
    expect(fn () => SearchInput::make('query')->type('email'))
        ->toThrow(InvalidArgumentException::class, '固定為 search')
        ->and(fn () => SearchInput::make('query')->clearable(true, '  '))
        ->toThrow(InvalidArgumentException::class, 'clear label')
        ->and(fn () => SearchInput::make('query')->clearable(fn () => true, '  ')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'clear label')
        ->and(fn () => SearchInput::make('query')->submitButton('  ')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'submit label');
});

it('renders accessible strict-selection comboboxes inside forms', function () {
    $html = Form::make([
        Combobox::make('country', '國家')
            ->key('country-picker')
            ->options([
                ComboboxOption::make('tw', '台灣')->description('Taiwan')->keywords(['台北', 'Taipei']),
                ComboboxOption::make('jp', '日本')->description('<Japan>'),
                ComboboxOption::make('us', '美國')->disabled(),
            ])
            ->selected('tw')
            ->placeholder('搜尋國家')
            ->emptyMessage('沒有符合的國家')
            ->required()
            ->helperText('輸入名稱後從清單選擇')
            ->state('filters.country')
            ->live('searchCountry', debounce: 200),
    ])->csrf(false)->toHtml();

    expect($html)
        ->toContain('data-component="combobox"')
        ->toContain('data-combobox')
        ->toContain('role="combobox"')
        ->toContain('aria-autocomplete="list"')
        ->toContain('aria-haspopup="listbox"')
        ->toContain('aria-expanded="false"')
        ->toContain('aria-controls="cg-combobox-')
        ->toContain('role="listbox"')
        ->toContain('role="option"')
        ->toContain('data-combobox-value="tw"')
        ->toContain('data-combobox-label="台灣"')
        ->toContain('data-combobox-search="台灣 Taiwan 台北 Taipei"')
        ->toContain('aria-selected="true"')
        ->toContain('aria-disabled="true"')
        ->toContain('value="台灣"')
        ->toContain('type="hidden" name="country" value="tw"')
        ->toContain('data-state-bind="filters.country"')
        ->toContain('data-linker-bind=')
        ->toContain('data-combobox-clear')
        ->toContain('沒有符合的國家')
        ->toContain('&lt;Japan&gt;');

    preg_match('/<input type="hidden"[^>]+data-linker-bind="([^"]+)"/', $html, $matches);
    $binding = json_decode(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true, flags: JSON_THROW_ON_ERROR);

    expect($binding)->toBe([[
        'call' => 'searchCountry',
        'on' => 'input',
        'args' => 'country',
        'debounce' => 200,
        'prevent' => false,
    ]]);
});

it('restores combobox old input and evaluates lazy definitions once', function () {
    session()->flashInput(['role' => 'editor']);
    $calls = ['options' => 0, 'selected' => 0, 'label' => 0];

    $html = Combobox::make('role', '角色')
        ->options(function () use (&$calls) {
            $calls['options']++;

            return [
                ComboboxOption::make('admin', function () use (&$calls) {
                    $calls['label']++;

                    return '管理員';
                }),
                ComboboxOption::make('editor', '編輯者'),
            ];
        })
        ->selected(function () use (&$calls) {
            $calls['selected']++;

            return 'admin';
        })
        ->toHtml();

    expect($html)
        ->toContain('type="hidden" name="role" value="editor"')
        ->toContain('value="編輯者"')
        ->and($calls)->toBe(['options' => 1, 'selected' => 1, 'label' => 1]);
});

it('supports shorthand options readonly mode and optional clearing', function () {
    $html = Combobox::make('status', '狀態')
        ->options(['draft' => '草稿', 'published' => '發布'])
        ->selected('published')
        ->readOnly()
        ->clearable(false)
        ->toHtml();

    expect($html)
        ->toContain('data-combobox-readonly="true"')
        ->toContain('readonly=""')
        ->toContain('data-combobox-value="draft"')
        ->toContain('type="hidden" name="status" value="published"')
        ->not->toContain('data-combobox-clear');
});

it('validates combobox options selected values and labels', function () {
    expect(fn () => ComboboxOption::make('', '空'))
        ->toThrow(InvalidArgumentException::class, 'value 不可為空')
        ->and(fn () => ComboboxOption::make('x', fn () => '  ')->toHtml())
        ->toThrow(InvalidArgumentException::class, '非空字串')
        ->and(fn () => Combobox::make('choice')->options(fn () => 42)->toHtml())
        ->toThrow(InvalidArgumentException::class, 'options 必須是 iterable')
        ->and(fn () => Combobox::make('choice')->options([
            ComboboxOption::make('same', '一'),
            ComboboxOption::make('same', '二'),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '重複 option value [same]')
        ->and(fn () => Combobox::make('choice')->options(['one' => '一'])->selected('missing')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'selected value [missing] 不存在')
        ->and(fn () => Combobox::make('choice')->selected(fn () => ['bad'])->toHtml())
        ->toThrow(InvalidArgumentException::class, 'selected value 必須可轉為字串')
        ->and(fn () => Combobox::make('choice')->options([
            ComboboxOption::make('locked', '鎖定')->disabled(),
        ])->selected('locked')->toHtml())
        ->toThrow(InvalidArgumentException::class, '不可指向 disabled option')
        ->and(fn () => Combobox::make('choice')->emptyMessage('  ')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'empty message')
        ->and(fn () => Combobox::make('choice')->clearable(fn () => true, '  ')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'clear label');
});
