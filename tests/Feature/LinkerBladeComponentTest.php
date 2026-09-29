<?php

use Illuminate\Support\Facades\Blade;

/** @return array<int, array<string, mixed>> */
function linkerBindingsFromHtml(string $html): array
{
    preg_match('/data-linker-bind="([^"]*)"/', $html, $matches);

    expect($matches)->toHaveKey(1);

    return json_decode(
        html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
}

it('keeps linkerBind working on native HTML', function () {
    $html = Blade::render(<<<'BLADE'
        <button @linkerBind([
            ['on' => 'click', 'call' => 'example', 'args' => 'keyword'],
        ])>Run</button>
        BLADE);

    expect(linkerBindingsFromHtml($html))->toBe([
        ['call' => 'example', 'on' => 'click', 'args' => 'keyword'],
    ]);
});

it('supports linkerBind on paired and self-closing Blade components', function () {
    $paired = Blade::render(<<<'BLADE'
        <x-forms.submit type="fit" :submit="false"
            @linkerBind([['on' => 'click', 'call' => 'example', 'args' => 'keyword']])
        >Run</x-forms.submit>
        BLADE);

    $selfClosing = Blade::render(<<<'BLADE'
        <x-forms.input-text label="Name" name="keyword"
            @linkerBind([['on' => 'blur', 'call' => 'example', 'debounce' => 300]])
        />
        BLADE);

    expect(linkerBindingsFromHtml($paired))->toBe([
        ['call' => 'example', 'on' => 'click', 'args' => 'keyword'],
    ])->and(linkerBindingsFromHtml($selfClosing))->toBe([
        ['call' => 'example', 'on' => 'blur', 'debounce' => 300],
    ]);
});

it('preserves variables nested values operators and mixed quotes', function () {
    $html = Blade::render(<<<'BLADE'
        <x-forms.input-text label="Name"
            @linkerBind([
                [
                    'on' => "input",
                    'call' => $call,
                    'args' => ['term' => "O'Reilly", 'filters' => ['active' => true]],
                    'prevent' => $count > 1,
                ],
            ])
        />
        BLADE, ['call' => 'example', 'count' => 2]);

    expect(linkerBindingsFromHtml($html))->toBe([[
        'call' => 'example',
        'on' => 'input',
        'args' => ['term' => "O'Reilly", 'filters' => ['active' => true]],
        'prevent' => true,
    ]]);
});

it('keeps component linkerBind placeholders isolated', function () {
    $html = Blade::render(<<<'BLADE'
        <x-forms.input-text label="First"
            @linkerBind([['call' => 'firstCall']])
        />
        <x-forms.input-text label="Second"
            @linkerBind([['call' => 'secondCall']])
        />
        BLADE);

    preg_match_all('/data-linker-bind="([^"]*)"/', $html, $matches);

    $bindings = array_map(
        fn (string $value) => json_decode(
            html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            true,
            flags: JSON_THROW_ON_ERROR,
        ),
        $matches[1],
    );

    expect($bindings)->toBe([
        [['call' => 'firstCall']],
        [['call' => 'secondCall']],
    ]);
});

it('does not compile linkerBind examples inside verbatim blocks', function () {
    $html = Blade::render(<<<'BLADE'
        {{-- <x-forms.input-text @linkerBind([['call' => 'commented']]) /> --}}
        @verbatim
        <x-forms.input-text @linkerBind([['call' => 'documented']]) />
        @endverbatim
        BLADE);

    expect(trim($html))->toBe(
        "<x-forms.input-text @linkerBind([['call' => 'documented']]) />"
    );
});

it('reports an unterminated component linkerBind expression clearly', function () {
    expect(fn () => Blade::compileString(<<<'BLADE'
        <x-forms.input-text
            @linkerBind([['call' => 'example']]
        />
        BLADE))
        ->toThrow(InvalidArgumentException::class, '@linkerBind 缺少結尾的 )');
});
