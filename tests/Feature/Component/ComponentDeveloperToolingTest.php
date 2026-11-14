<?php

use App\Component\Action\Action;
use App\Component\Catalog\ComponentApiSnapshot;
use App\Component\Catalog\ComponentCatalog;
use App\Component\Catalog\ComponentCatalogAuditor;
use App\Component\Catalog\ComponentCategory;
use App\Component\Catalog\ComponentDefinition;
use App\Component\Catalog\ComponentVisualSnapshot;
use App\Component\Component;
use App\Component\ScaffoldProbe\ScaffoldProbe;
use Illuminate\Filesystem\Filesystem;

it('keeps the built-in Catalog structurally complete', function () {
    $result = app(ComponentCatalogAuditor::class)->audit(app(ComponentCatalog::class));

    expect($result['errors'])->toBe([])
        ->and($result['warnings'])->toBe([])
        ->and($result['stats'])->toBe([
            'registered' => 61,
            'discovered' => 61,
            'errors' => 0,
            'warnings' => 0,
        ]);

    $this->artisan('component:lint')
        ->expectsTable(
            ['Registered', 'Discovered', 'Errors', 'Warnings'],
            [[61, 61, 0, 0]],
        )
        ->assertSuccessful();
});

it('fails Catalog lint for an invalid extension view', function () {
    app(ComponentCatalog::class)->register(new ComponentDefinition(
        id: 'lint-probe',
        componentClass: CatalogLintProbe::class,
        label: 'Lint probe',
        category: ComponentCategory::Content,
        package: 'tests/probe',
    ));

    $this->artisan('component:lint')
        ->expectsOutputToContain('view 不存在')
        ->assertFailed();
});

it('previews component scaffolding without writing files', function () {
    $files = app(Filesystem::class);
    $directory = app_path('Component/ScaffoldPreview');
    $files->deleteDirectory($directory);

    $this->artisan('make:component', [
        'name' => 'ScaffoldPreview',
        '--type' => 'field',
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('--dry-run')
        ->expectsOutputToContain('scaffold-preview')
        ->assertSuccessful();

    expect($files->exists($directory))->toBeFalse();
});

it('creates co-located typed component files and explicit Catalog registration', function () {
    $files = app(Filesystem::class);
    $directory = app_path('Component/ScaffoldProbe');
    $catalogPath = app_path('Component/Catalog/BuiltinComponents.php');
    $catalogBefore = $files->get($catalogPath);
    $files->deleteDirectory($directory);

    try {
        $this->artisan('make:component', [
            'name' => 'ScaffoldProbe',
            '--type' => 'action',
            '--label' => 'Scaffold Probe',
        ])
            ->expectsOutputToContain('已註冊 Catalog id [scaffold-probe]')
            ->assertSuccessful();

        $classPath = $directory.'/ScaffoldProbe.php';
        $viewPath = $directory.'/ScaffoldProbeView.blade.php';

        expect($files->exists($classPath))->toBeTrue()
            ->and($files->exists($viewPath))->toBeTrue()
            ->and($files->get($classPath))->toContain('class ScaffoldProbe extends Action')
            ->and($files->get($viewPath))->toContain('data-component="scaffold-probe"')
            ->and($files->get($catalogPath))->toContain(
                "['scaffold-probe', \\App\\Component\\ScaffoldProbe\\ScaffoldProbe::class, 'Scaffold Probe', ComponentCategory::Action],"
            );

        require_once $classPath;
        $html = ScaffoldProbe::make('執行')->toHtml();
        expect($html)->toContain('data-component="scaffold-probe"')->toContain('執行');
    } finally {
        $files->put($catalogPath, $catalogBefore);
        $files->deleteDirectory($directory);
    }
});

it('rejects unsafe or contradictory component scaffold options', function () {
    $this->artisan('make:component', [
        'name' => '../Escape',
        '--dry-run' => true,
    ])->assertFailed();

    $this->artisan('make:component', [
        'name' => 'WrongField',
        '--type' => 'field',
        '--category' => 'content',
        '--dry-run' => true,
    ])->assertFailed();

    $this->artisan('make:component', [
        'name' => 'UnknownType',
        '--type' => 'widget',
        '--dry-run' => true,
    ])->assertFailed();
});

it('creates deterministic deduplicated public API signatures', function () {
    $snapshot = app(ComponentApiSnapshot::class);
    $first = $snapshot->generate(app(ComponentCatalog::class));
    $second = $snapshot->generate(app(ComponentCatalog::class));

    expect($first)->toBe($second)
        ->and($first['schema'])->toBe(1)
        ->and($first['components'])->toHaveCount(61)
        ->and($first['components']['button']['publicMethods'])->toContain('make', 'linkerCall')
        ->and($first['types'])->toHaveKey(Action::class)
        ->and($first['checksum'])->toMatch('/^[a-f0-9]{64}$/');
});

it('writes and detects drift in API snapshots', function () {
    $files = app(Filesystem::class);
    $relative = 'storage/framework/testing/component-api-snapshot.json';
    $path = base_path($relative);
    $files->delete($path);

    try {
        $this->artisan('component:snapshot', ['path' => $relative])->assertSuccessful();
        $this->artisan('component:snapshot', ['path' => $relative, '--check' => true])->assertSuccessful();

        $files->put($path, "{}\n");
        $this->artisan('component:snapshot', ['path' => $relative, '--check' => true])
            ->expectsOutputToContain('snapshot 已漂移')
            ->assertFailed();
    } finally {
        $files->delete($path);
    }
});

it('writes and detects drift in deterministic visual baselines', function () {
    $files = app(Filesystem::class);
    $relative = 'storage/framework/testing/component-visual-snapshot';
    $path = base_path($relative);
    $files->deleteDirectory($path);

    try {
        $generated = app(ComponentVisualSnapshot::class)->generate();
        expect($generated['pages'])->toHaveCount(4)
            ->and($generated['manifest']['componentCss'])->toMatch('/^[a-f0-9]{64}$/');

        $this->artisan('component:visual-snapshot', ['path' => $relative])->assertSuccessful();
        $this->artisan('component:visual-snapshot', ['path' => $relative, '--check' => true])->assertSuccessful();

        $files->append($path.'/overview.html', '<!-- drift -->');
        $this->artisan('component:visual-snapshot', ['path' => $relative, '--check' => true])
            ->expectsOutputToContain('Visual baseline 已漂移 [overview.html]')
            ->assertFailed();
    } finally {
        $files->deleteDirectory($path);
    }
});

final class CatalogLintProbe extends Component
{
    protected string $view = 'cg-component::Missing.MissingView';

    public static function make(): static
    {
        return new self;
    }
}
