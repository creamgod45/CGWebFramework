<?php

use App\Cluster\Cluster;
use App\Component\Card\Card;
use App\Component\Catalog\ComponentCatalog;
use App\Component\Catalog\ComponentCategory;
use App\Component\Catalog\ComponentDefinition;
use App\Component\Catalog\ComponentShowcase;
use App\Component\Component;
use App\Component\SegmentedControl\SegmentedControl;
use App\Component\TextInput\TextInput;
use App\Page\Page;
use App\Schema\Entries;
use Illuminate\Support\HtmlString;

it('publishes an explicit catalog for every top-level framework component', function () {
    $catalog = app(ComponentCatalog::class);

    expect($catalog->count())->toBe(60)
        ->and($catalog->get('button')->isAction())->toBeTrue()
        ->and($catalog->get('segmented-control')->isField())->toBeTrue()
        ->and($catalog->get('card')->componentClass())->toBe(Card::class)
        ->and($catalog->all(ComponentCategory::Accessibility))->toHaveCount(2)
        ->and(array_map(
            static fn (ComponentDefinition $definition): string => $definition->id(),
            $catalog->search('audio'),
        ))->toContain('sound');
});

it('supports explicit application extensions without partial registration', function () {
    $catalog = new ComponentCatalog;
    $probe = new ComponentDefinition(
        id: 'catalog-probe',
        componentClass: CatalogProbeComponent::class,
        label: 'Catalog probe',
        category: ComponentCategory::Content,
        tags: ['Probe', 'probe'],
        package: 'tests/catalog-probe',
        since: '1.2.0',
    );

    $catalog->register($probe);

    expect($catalog->get('catalog-probe')->tags())->toBe(['probe'])
        ->and($catalog->get('catalog-probe')->package())->toBe('tests/catalog-probe')
        ->and(fn () => $catalog->register($probe))
        ->toThrow(LogicException::class, '已註冊')
        ->and(fn () => $catalog->register(new ComponentDefinition(
            id: 'same-class',
            componentClass: CatalogProbeComponent::class,
            label: 'Same class',
            category: ComponentCategory::Content,
        )))
        ->toThrow(LogicException::class, '已由 [catalog-probe] 註冊');

    expect(fn () => $catalog->registerMany([
        'text-input' => [
            'class' => TextInput::class,
            'label' => 'Text input',
            'category' => 'field',
        ],
        'broken' => [
            'class' => stdClass::class,
            'label' => 'Broken',
            'category' => 'field',
        ],
    ]))->toThrow(InvalidArgumentException::class, '必須繼承')
        ->and($catalog->has('text-input'))->toBeFalse();
});

it('validates catalog metadata and lookup boundaries', function () {
    expect(fn () => new ComponentDefinition(
        id: 'Bad Id',
        componentClass: CatalogProbeComponent::class,
        label: 'Bad',
        category: ComponentCategory::Content,
    ))->toThrow(InvalidArgumentException::class, 'id 不合法')
        ->and(fn () => ComponentDefinition::fromArray('probe', [
            'class' => CatalogProbeComponent::class,
            'label' => 'Probe',
            'category' => 'unknown',
        ]))->toThrow(InvalidArgumentException::class, '未知的 Component category')
        ->and(fn () => (new ComponentCatalog)->get('missing'))
        ->toThrow(InvalidArgumentException::class, '找不到 [missing]');
});

it('renders segmented control as an accessible native radio group', function () {
    $html = SegmentedControl::make('density', new HtmlString('<strong>介面密度</strong>'))
        ->options([
            'comfortable' => '<舒適>',
            'compact' => new HtmlString('<em>緊湊</em>'),
        ])
        ->selected('compact')
        ->disableOptions(['comfortable'])
        ->required()
        ->block()
        ->size('lg')
        ->toHtml();

    expect($html)
        ->toContain('data-component="segmented-control"')
        ->toContain('<fieldset')
        ->toContain('<strong>介面密度</strong>')
        ->toContain('&lt;舒適&gt;')
        ->toContain('<em>緊湊</em>')
        ->toContain('value="compact" checked')
        ->toContain('value="comfortable"')
        ->toContain('disabled')
        ->toContain('cg-segmented-control--block')
        ->toContain('cg-segmented-control__group--lg');
});

it('applies old input and rejects invalid segmented control definitions', function () {
    session()->flashInput(['density' => 'comfortable']);

    $html = SegmentedControl::make('density', '介面密度')
        ->options(['comfortable' => '舒適', 'compact' => '緊湊'])
        ->selected('compact')
        ->toHtml();

    expect($html)->toMatch('/value="comfortable" checked/')
        ->and(fn () => SegmentedControl::make('density')->options([])->toHtml())
        ->toThrow(InvalidArgumentException::class, '至少需要一個 option')
        ->and(fn () => SegmentedControl::make('density')->options(fn () => 'invalid')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'options 必須是 iterable')
        ->and(fn () => SegmentedControl::make('density')->options(['a' => new stdClass])->toHtml())
        ->toThrow(InvalidArgumentException::class, 'label 必須是字串或 Htmlable')
        ->and(fn () => SegmentedControl::make('density')->size('xl'))
        ->toThrow(InvalidArgumentException::class, 'size 只接受');
});

it('lets a cluster select and render one active page while resolving lazy pages once', function () {
    $calls = 0;
    $overview = Page::make('總覽')->key('overview')->schemas([
        Entries::make([Card::make('overview-body')]),
    ]);
    $settings = Page::make('設定')->key('settings')->schemas([
        Entries::make([Card::make('settings-body')]),
    ]);

    $cluster = Cluster::make('管理中心')->pages([
        function () use (&$calls, $overview): Page {
            $calls++;

            return $overview;
        },
        $settings,
    ])->activePage('settings');

    $html = $cluster->toHtml();

    expect($html)
        ->toContain('aria-current="page"')
        ->toContain('data-active-page="settings"')
        ->toContain('settings-body')
        ->not->toContain('overview-body')
        ->and($calls)->toBe(1)
        ->and(fn () => $cluster->activePage('missing')->toHtml())
        ->toThrow(InvalidArgumentException::class, '找不到可見 Page [missing]');
});

it('provides a development showcase that traverses the complete composition graph', function () {
    $showcase = app(ComponentShowcase::class)->make('fields', '/component-catalog');
    $html = $showcase->toHtml();

    expect($html)
        ->toContain('data-cluster="component-framework"')
        ->toContain('data-active-page="fields"')
        ->toContain('data-page="fields"')
        ->toContain('cg-schema--form')
        ->toContain('data-component="segmented-control"')
        ->toContain('/component-catalog?page=catalog');
});

it('keeps the HTTP showcase behind its development configuration boundary', function () {
    config()->set('cg-components.showcase.enabled', false);
    $this->get('/component-catalog')->assertNotFound();

    config()->set('cg-components.showcase.enabled', true);
    $this->get('/component-catalog?page=catalog')
        ->assertOk()
        ->assertSee('CG Component Framework')
        ->assertSee('Component Catalog')
        ->assertSee('SegmentedControl');

    $this->get('/component-catalog?page=missing')->assertNotFound();
});

it('exposes the catalog to human and machine-readable CLI consumers', function () {
    $this->artisan('component:list', ['--category' => 'accessibility'])
        ->expectsOutputToContain('skip-link')
        ->expectsOutputToContain('visually-hidden')
        ->expectsOutputToContain('2 component(s)')
        ->assertSuccessful();

    $this->artisan('component:list', ['--search' => 'audio', '--json' => true])
        ->expectsOutputToContain('"id": "sound"')
        ->assertSuccessful();

    $this->artisan('component:list', ['--category' => 'missing'])
        ->expectsOutputToContain('未知的 Component category [missing]')
        ->assertFailed();
});

final class CatalogProbeComponent extends Component
{
    protected string $view = 'catalog-probe';
}
