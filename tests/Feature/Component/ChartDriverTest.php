<?php

use App\Component\Chart\Chart;
use App\Component\Chart\ChartCapabilities;
use App\Component\Chart\ChartDriverManager;
use App\Component\Chart\ChartSeries;
use App\Component\Chart\Contracts\ChartDriver;
use App\Component\Chart\Drivers\ChartJsDriver;
use App\Component\Chart\Drivers\ManifestDriver;
use App\Component\Chart\Facades\ChartDrivers;
use App\Component\Chart\Testing\ChartAssert;
use App\Component\Chart\Testing\ChartDriverContract;
use PHPUnit\Framework\AssertionFailedError;

/** 最小第三方驅動：只需要一份 manifest。 */
function demoDriver(array $capabilities = ['type:line', 'type:column', 'legend', 'cursor', 'zoom', 'export:png']): ChartDriver
{
    $path = tempnam(sys_get_temp_dir(), 'chart-driver').'.json';
    file_put_contents($path, json_encode(['name' => 'demo', 'capabilities' => $capabilities]));

    return new class($path) extends ManifestDriver
    {
        public function __construct(private readonly string $path) {}

        protected function manifestPath(): string
        {
            return $this->path;
        }

        public function validate(array $spec): array
        {
            return ($spec['driverOptions']['demo']['broken'] ?? false) ? ['demo：broken 選項不可為 true。'] : [];
        }
    };
}

beforeEach(fn () => ChartDriverManager::forgetRegistrations());

afterEach(function () {
    Chart::flushPresets();
    ChartDriverManager::forgetRegistrations();
});

it('ships amcharts and chartjs and every registered driver satisfies the PHP contract', function (string $name) {
    $driver = app(ChartDriverManager::class)->get($name);

    expect(ChartDriverContract::violations($driver))->toBe([]);
})->with(['amcharts', 'chartjs']);

it('keeps PHP capabilities and the frontend driver.json manifests in sync', function () {
    foreach (['amcharts', 'chartjs'] as $name) {
        $manifest = json_decode(file_get_contents(resource_path("js/chart/drivers/{$name}/driver.json")), true);

        expect(app(ChartDriverManager::class)->get($name)->capabilities())->toBe($manifest['capabilities'])
            ->and(array_diff($manifest['capabilities'], ChartCapabilities::KNOWN))->toBe([]);
    }
});

it('derives required capabilities exactly like the frontend (shared fixtures)', function () {
    $fixtures = json_decode(file_get_contents(base_path('tests/Fixtures/chart-capabilities.json')), true);

    foreach ($fixtures as $fixture) {
        // JS 的 normalizeSpec 會補預設值；PHP 規格本來就完整，所以只補同樣的預設
        $spec = $fixture['spec'] + ['legend' => true];
        $spec['zoom'] = ($spec['zoom'] ?? []) + ['x' => true, 'y' => false, 'mode' => 'select', 'wheel' => false];
        $spec['cursor'] ??= 'cross';

        expect(ChartCapabilities::required($spec, $fixture['driver']))->toBe($fixture['required'], $fixture['name']);
    }
});

it('selects the driver from config, per chart, and exposes it in the spec', function () {
    $chart = fn () => Chart::make('d')->line()->categoryField('m')->series([ChartSeries::make('v', 'V')]);

    expect(ChartAssert::for($chart())->driver('amcharts')->spec()['driver'])->toBe('amcharts');

    ChartAssert::for($chart()->driver('chartjs'))->driver('chartjs')->renders('data-chart=');

    config(['cg-components.chart.driver' => 'chartjs']);
    app()->forgetInstance(ChartDriverManager::class);

    ChartAssert::for($chart())->driver('chartjs');
    ChartAssert::for($chart()->driver('amcharts'))->driver('amcharts');

    expect(fn () => $chart()->driver('nope')->toHtml())->toThrow(InvalidArgumentException::class, 'nope');
});

it('lets applications register their own driver through the manager', function () {
    app(ChartDriverManager::class)->extend('demo', fn () => demoDriver());

    expect(ChartDriverContract::violations(app(ChartDriverManager::class)->get('demo')))->toBe([]);

    $chart = Chart::make('d')->driver('demo')->line()->categoryField('m')->series([ChartSeries::make('v', 'V')]);

    ChartAssert::for($chart)->driver('demo')->supportedByDriver();
});

it('reports unsupported capabilities and can refuse them on the server', function () {
    app(ChartDriverManager::class)->extend('demo', fn () => demoDriver());

    $chart = Chart::make('d')->driver('demo')->column()->categoryField('m')
        ->series([ChartSeries::make('v', 'V')->y2()])
        ->exportable(['png', 'pdf'])->syncZoom('g')->cursor('multi');

    ChartAssert::for($chart)->requires('axes:y2', 'sync', 'cursor:multi', 'export:pdf')
        ->unsupportedByDriver('axes:y2', 'cursor:multi', 'export:pdf', 'sync');

    expect($chart->unsupported())->toContain('axes:y2', 'export:pdf')
        ->and(fn () => $chart->requireSupport())->toThrow(InvalidArgumentException::class, 'axes:y2');
});

it('runs driver specific validation and keeps driver options namespaced', function () {
    app(ChartDriverManager::class)->extend('demo', fn () => demoDriver());

    $chart = Chart::make('d')->driver('demo')->line()->categoryField('m')->series([ChartSeries::make('v', 'V')])
        ->driverOptions('demo', ['theme' => ['dark' => true]])
        ->driverOptions('demo', ['theme' => ['font' => 'x']])
        ->amchart(['chart' => ['paddingTop' => 4]]);

    ChartAssert::for($chart)
        ->driverOption('demo', 'theme', ['dark' => true, 'font' => 'x'])
        ->driverOption('amcharts', 'merge.chart.paddingTop', 4)
        ->lacksDriverOption('chartjs', 'merge');

    expect(fn () => $chart->driverOptions('demo', ['broken' => true])->toHtml())->toThrow(InvalidArgumentException::class, 'broken');
});

it('makes native() target whichever driver is active', function () {
    $chart = Chart::make('d')->driver('chartjs')->line()->categoryField('m')->series([ChartSeries::make('v', 'V')])
        ->native(['options' => ['plugins' => ['legend' => ['display' => false]]]]);

    ChartAssert::for($chart)->driverOption('chartjs', 'merge.options.plugins.legend.display', false)->requires('native');
});

it('requires raw charts to carry their amcharts config', function () {
    ChartAssert::for(Chart::make('r')->rawConfig(['type' => 'XYChart']))->driver('amcharts')->type('raw')->driverOption('amcharts', 'raw.type', 'XYChart');
});

it('supports macros, conditionals, presets and per-instance spec taps', function () {
    Chart::macro('revenue', fn (string $key = 'revenue') => $this->line()->categoryField('m')->series([ChartSeries::make($key, '營收')]));
    ChartSeries::macro('money', fn () => $this->labels(format: '$#,###'));
    Chart::definePreset('dashboard', fn (Chart $chart) => $chart->cursor('multi')->syncZoom('dash')->exportable(['png']));

    $chart = Chart::make('m')->revenue()->preset('dashboard')
        ->when(true, fn (Chart $c) => $c->title('Hi'))
        ->unless(true, fn (Chart $c) => $c->title('Never'))
        ->tapSpec(fn (array $spec) => $spec + ['x-tenant' => 7]);

    ChartAssert::for($chart)->hasSeries('revenue')->cursor('multi')->syncGroup('dash')->exports(['png']);

    expect($chart->spec()['x-tenant'])->toBe(7)
        ->and(ChartSeries::make('v', 'V')->money()->toArray()['labels']['format'])->toBe('$#,###')
        ->and(fn () => Chart::make('x')->preset('missing'))->toThrow(InvalidArgumentException::class, 'missing')
        ->and(fn () => Chart::make('x')->nopeMacro())->toThrow(BadMethodCallException::class);

    Chart::flushMacros();
    ChartSeries::flushMacros();
});

it('asserts directly on rendered HTML as well', function () {
    $html = Chart::make('h')->column()->categoryField('m')->series([ChartSeries::make('v', 'V')->y2()])->data([['m' => 'a', 'v' => 1]])->toHtml();

    ChartAssert::for($html)->type('column')->hasSeries('v', axis: 2)->seriesCount(1)->requires('axes:y2')->supportedByDriver();

    expect(fn () => ChartAssert::for($html)->type('pie'))->toThrow(AssertionFailedError::class);
});

it('registers drivers through the ChartDrivers facade from anywhere, applied lazily', function () {
    ChartDrivers::register('demo', fn () => demoDriver());

    // 註冊在 manager 建立前或後都有效：重建 singleton 也不會遺失
    app()->forgetInstance(ChartDriverManager::class);

    expect(ChartDrivers::has('demo'))->toBeTrue()
        ->and(ChartDrivers::names())->toBe(['amcharts', 'chartjs', 'demo'])
        ->and(ChartDrivers::origin('demo'))->toStartWith('tests/Feature/Component/ChartDriverTest.php:')
        ->and(ChartDrivers::origin('amcharts'))->toBe('built-in');

    ChartAssert::for(Chart::make('d')->driver('demo')->line()->categoryField('m')->series([ChartSeries::make('v', 'V')]))->driver('demo');
});

it('never silently overwrites a driver registered elsewhere', function () {
    ChartDrivers::register('demo', fn () => demoDriver());

    expect(fn () => ChartDrivers::register('demo', fn () => demoDriver()))
        ->toThrow(InvalidArgumentException::class, '重複註冊');

    ChartDriverManager::forgetRegistrations();
    ChartDrivers::register('amcharts', fn () => demoDriver());

    expect(fn () => ChartDrivers::names())->toThrow(InvalidArgumentException::class, '已由 built-in 提供');
});

it('replaces a driver only when asked explicitly', function () {
    $custom = new class extends ManifestDriver
    {
        protected function manifestPath(): string
        {
            return resource_path('js/chart/drivers/amcharts/driver.json');
        }
    };

    ChartDrivers::replace('amcharts', $custom);

    expect(ChartDrivers::get('amcharts'))->toBe($custom)
        ->and(ChartDrivers::origin('amcharts'))->toContain('ChartDriverTest.php');
});

it('accepts a class name, an instance or a factory, and checks what it builds', function () {
    config(['cg-components.chart.drivers' => ['chartjs-copy' => ChartJsDriver::class]]);

    expect(fn () => ChartDrivers::get('chartjs-copy'))->toThrow(InvalidArgumentException::class, 'name() [chartjs]')
        ->and(fn () => ChartDrivers::register('Bad Name', fn () => demoDriver()))->toThrow(InvalidArgumentException::class, '小寫');

    ChartDrivers::register('not-a-driver', fn () => new stdClass);

    expect(fn () => ChartDrivers::get('not-a-driver'))->toThrow(InvalidArgumentException::class, '必須實作');
});
