<?php

use App\Cluster\Cluster;
use App\Component\Button\Button;
use App\Component\Card\Card;
use App\Component\Card\CardController;
use App\Component\Card\CardLinker;
use App\Component\Skeleton\Skeleton;
use App\Http\Controllers\CalculatorDemoController;
use App\Page\Page;
use App\Schema\Actions;
use App\Schema\Entries;
use App\Schema\Form;
use App\Schema\Schema;
use App\Support\Linker\LinkerResponse;
use App\Support\RenderAttributes;
use Illuminate\Support\HtmlString;

it('renders a card as the smallest composable node and escapes plain strings', function () {
    $card = Card::make('<script>alert(1)</script>')
        ->description('安全描述')
        ->attribute('data-label', 'a" onmouseover="bad()')
        ->body([
            '<strong>plain text</strong>',
            new HtmlString('<span data-safe-html>trusted</span>'),
        ])
        ->actions(Actions::make([
            Button::make('子動作')->key('nested-action'),
        ]));

    $html = $card->toHtml();

    expect($html)
        ->toContain('data-component="card"')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->toContain('&lt;strong&gt;plain text&lt;/strong&gt;')
        ->toContain('<span data-safe-html>trusted</span>')
        ->toContain('data-label="a&quot; onmouseover=&quot;bad()"')
        ->toContain('data-schema="actions"')
        ->not->toContain('<script>alert(1)</script>');
});

it('composes components into schemas schemas into pages and pages into clusters', function () {
    $form = Form::make([
        Card::make('帳號資料')->key('account-card'),
    ])->key('account-form')->method('POST')->action('/accounts');

    $entries = Entries::make([
        Card::make('最近活動')->key('activity-card'),
    ])->key('activity-entries');

    $page = Page::make('帳號管理')
        ->key('accounts')
        ->url('/accounts')
        ->schemas([$form, $entries]);

    $cluster = Cluster::make('系統管理')->pages([$page]);

    expect($page->toHtml())
        ->toContain('data-page="accounts"')
        ->toContain('<form')
        ->toContain('action="/accounts"')
        ->toContain('data-schema="entries"')
        ->and($cluster->page('accounts'))->toBe($page)
        ->and($cluster->toHtml())
        ->toContain('data-cluster=')
        ->toContain('href="/accounts"');
});

it('enforces boundaries between each composition layer', function () {
    expect(fn () => Page::make('錯誤頁')->schemas([Card::make('不能直接放')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Schema\\Schema')
        ->and(fn () => Cluster::make('錯誤群組')->pages([Form::make()]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Page\\Page');
});

it('rejects duplicate node keys in the same collection', function () {
    $schema = Schema::make([
        Card::make('A')->key('duplicate'),
        Card::make('B')->key('duplicate'),
    ]);

    expect(fn () => $schema->getComponents()->all())
        ->toThrow(InvalidArgumentException::class, '重複節點 key [duplicate]');
});

it('supports lazy and conditional component definitions', function () {
    $schema = Schema::make([
        fn () => Card::make('延遲元件')->key('lazy'),
        Card::make('隱藏元件')->hidden(),
    ]);

    expect($schema->toHtml())
        ->toContain('延遲元件')
        ->not->toContain('隱藏元件');
});

it('keeps local card interactions request free and rejects unsafe links', function () {
    $html = Card::make('可收合內容')
        ->key('local-card')
        ->collapsible(collapsed: true)
        ->body('內容')
        ->toHtml();

    expect($html)
        ->toContain('data-render-blade-object="local-card"')
        ->toContain('data-state-toggle="collapsed"')
        ->toContain('data-state-init="collapsed=true"')
        ->not->toContain('data-linker=')
        ->and(fn () => Card::make('危險連結')->url('javascript:alert(1)'))
        ->toThrow(InvalidArgumentException::class, '只接受相對網址')
        ->and(fn () => Card::make('危險圖片')->image('data:text/html,bad'))
        ->toThrow(InvalidArgumentException::class, '安全的相對、http 或 https');
});

it('exposes renderBlade as a fluent component capability', function () {
    $html = Card::make('重新計算')
        ->renderObject('calculator-card', ['render'])
        ->renderBlade(
            CalculatorDemoController::class,
            params: ['a' => 1, 'b' => 2, 'op' => '+'],
            target: '#result',
        )
        ->toHtml();

    expect($html)
        ->toContain('data-render-blade-object="calculator-card"')
        ->toContain('data-cg-event="renderBlade"')
        ->toContain('data-render-name="App\\Http\\Controllers\\CalculatorDemoController"')
        ->toContain('data-render-target="#result"');
});

it('exposes renderAuto as a fluent capability with the placeholder inside', function () {
    $html = Schema::make([Skeleton::make('載入結果')->lines(2)])
        ->attribute('id', 'result')
        ->renderObject('calculator', ['render'])
        ->renderAuto(CalculatorDemoController::class, params: ['a' => 1, 'b' => 2, 'op' => '+'])
        ->toHtml();

    // 與 Blade 的 @renderAuto 輸出同一組屬性
    $expected = (string) RenderAttributes::auto(CalculatorDemoController::class, params: ['a' => 1, 'b' => 2, 'op' => '+']);

    expect($html)
        ->toContain('id="result"')
        ->toContain($expected)
        ->toContain('data-render-auto=""')
        ->not->toContain('data-cg-event="renderBlade"')
        ->toContain('data-component="skeleton"');
});

it('rejects renderAuto without an id or combined with renderBlade', function () {
    expect(fn () => Schema::make([])->renderAuto(CalculatorDemoController::class)->toHtml())
        ->toThrow('renderAuto() 需要節點 id')
        ->and(fn () => Schema::make([])
            ->attribute('id', 'x')
            ->renderBlade(CalculatorDemoController::class)
            ->renderAuto(CalculatorDemoController::class)
            ->toHtml())
        ->toThrow('不能用在同一個節點');
});

it('keeps card linker state on the server', function () {
    $linker = new CardLinker;
    $linker->mount(['collapsed' => false]);

    $response = $linker->dispatch('toggle', [], 1);

    expect($response)
        ->toBeInstanceOf(LinkerResponse::class)
        ->and((array) $response->toArray()['data'])->toBe(['collapsed' => true])
        ->and($linker->state())->toBe(['collapsed' => true]);
});

it('renders a card through the renderBlade controller adapter', function () {
    $html = app(CardController::class)->renderCallSafely([
        'title' => '<script>bad()</script>',
        'description' => '動態內容',
        'color' => 'not-allowed',
        'url' => 'javascript:bad()',
    ])->render();

    expect($html)
        ->toContain('cg-card--default')
        ->toContain('&lt;script&gt;bad()&lt;/script&gt;')
        ->not->toContain('href=')
        ->not->toContain('<script>bad()</script>');
});
