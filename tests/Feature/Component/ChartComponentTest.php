<?php

use App\Component\Catalog\ComponentCatalog;
use App\Component\Chart\Chart;
use App\Component\Chart\ChartSeries;
use App\Models\User;
use Illuminate\Support\Carbon;

function chartSpecFrom(string $html): array
{
    preg_match('/data-chart="([^"]+)"/', $html, $matches);

    return json_decode(html_entity_decode($matches[1], ENT_QUOTES), true, flags: JSON_THROW_ON_ERROR);
}

it('is registered in the explicit component catalog', function () {
    expect(app(ComponentCatalog::class)->get('chart')->componentClass())->toBe(Chart::class);
});

it('renders every trait as an attribute-addressable spec', function () {
    $html = Chart::make('sales')
        ->line()
        ->dateField('date')
        ->time(['1M', 'all'], ['week', 'month'])
        ->series([
            ChartSeries::make('revenue', '營收')->labels(angle: -45, style: 'pill', minGap: 48)->color('#2563eb'),
            ChartSeries::make('margin', '毛利率')->y2()->type('column'),
        ])
        ->axis(1, '營收', min: 0)
        ->axis(2, '百分比', format: '#.#%')
        ->cursor('multi')
        ->syncZoom('dash')
        ->scrollbar()
        ->exportable(['png', 'csv', 'pdf'], 'sales')
        ->font('Noto Sans TC', 'notosans-tc')
        ->style(['lineWidth' => 3, 'textColor' => '#111827'])
        ->amchart(['chart' => ['paddingTop' => 12]])
        ->hook('salesTweaks')
        ->data([['date' => '2026-01-01', 'revenue' => 10, 'margin' => 0.2]])
        ->toHtml();

    $spec = chartSpecFrom($html);

    expect($spec['type'])->toBe('line')
        ->and($spec['cursor'])->toBe('multi')
        ->and($spec['sync'])->toBe('dash')
        ->and($spec['series'][0]['labels'])->toMatchArray(['angle' => -45, 'style' => 'pill', 'minGap' => 48])
        ->and($spec['series'][1]['axis'])->toBe(2)
        ->and($spec['axes']['y2']['format'])->toBe('#.#%')
        ->and($spec['time']['granularity'])->toBe(['week', 'month'])
        ->and($spec['export']['font'])->toBe('notosans-tc')
        ->and($spec['driverOptions']['amcharts']['merge']['chart']['paddingTop'])->toBe(12)
        ->and($spec['hook'])->toBe('salesTweaks')
        ->and($html)->toContain('data-chart-range="1M"')
        ->toContain('data-chart-granularity')
        ->toContain('data-chart-export="pdf"')
        ->toContain('data-chart-readout')
        ->toContain('data-chart-canvas');
});

it('converts dates to millisecond timestamps and escapes embedded data safely', function () {
    $html = Chart::make('safe')
        ->dateField('d')
        ->series([ChartSeries::make('v')])
        ->data([['d' => '2026-03-01', 'v' => 1, 'note' => '</script><script>alert(1)</script>']])
        ->toHtml();

    expect($html)->not->toContain('</script><script>alert')
        ->and($html)->toContain((string) Carbon::parse('2026-03-01')->valueOf());
});

it('mounts on a linker host and exposes the source as attributes', function () {
    $this->actingAs(User::factory()->make(['id' => 1]));

    $html = Chart::make('live')
        ->categoryField('label')
        ->series([ChartSeries::make('v')])
        ->linker('test')
        ->source('example', ['range' => '7d'])
        ->refresh(30)
        ->window(120)
        ->toHtml();

    expect($html)->toContain('data-chart-source="example"')
        ->toContain('data-linker')
        ->toContain('data-chart-reload');
    expect(chartSpecFrom($html))->toMatchArray(['refresh' => 30, 'window' => 120]);
});

it('builds gantt categories, links and progress from tasks', function () {
    $spec = chartSpecFrom(
        Chart::gantt('plan')
            ->ganttOptions(['durationUnit' => 'day'])
            ->tasks([
                ['id' => 'a', 'name' => '設計', 'start' => '2026-01-05', 'duration' => 3, 'progress' => 50, 'link' => ['b']],
                ['id' => 'b', 'name' => '開發', 'start' => '2026-01-08', 'duration' => 5, 'parent' => 'a'],
            ])
            ->toHtml(),
    );

    expect($spec['gantt']['categories'][1]['parentId'])->toBe('a')
        ->and($spec['gantt']['items'][0]['progress'])->toBe(0.5)
        ->and($spec['gantt']['items'][0]['linkTo'])->toBe(['b']);
});

it('keeps rawConfig as a first-class native amCharts escape hatch', function () {
    $spec = chartSpecFrom(
        Chart::make('raw')->rawConfig(['type' => 'XYChart', 'settings' => ['panX' => true]])->exportable(['png'])->toHtml(),
    );

    expect($spec['type'])->toBe('raw')->and($spec['driverOptions']['amcharts']['raw']['type'])->toBe('XYChart');
});

it('fails loudly on inconsistent configuration', function (callable $make) {
    expect($make)->toThrow(InvalidArgumentException::class);
})->with([
    'no series' => [fn () => Chart::make('x')->categoryField('a')->toHtml()],
    'xy without axis field' => [fn () => Chart::make('x')->series([ChartSeries::make('v')])->toHtml()],
    'refresh without source' => [fn () => Chart::make('x')->categoryField('a')->series([ChartSeries::make('v')])->refresh(5)->toHtml()],
    'source without linker' => [fn () => Chart::make('x')->categoryField('a')->series([ChartSeries::make('v')])->source('load')->toHtml()],
    'bad cursor' => [fn () => Chart::make('x')->cursor('laser')],
    'bad format' => [fn () => Chart::make('x')->exportable(['exe'])],
    'bad colour' => [fn () => ChartSeries::make('v')->color('red;background:url(x)')],
    'duplicate series' => [fn () => Chart::make('x')->series([ChartSeries::make('v'), ChartSeries::make('v')])],
    'horizontal bar with y2' => [fn () => Chart::make('x')->bar()->categoryField('a')->series([ChartSeries::make('v')->y2()])->toHtml()],
    'gantt dangling link' => [fn () => Chart::gantt('g')->tasks([['id' => 'a', 'name' => 'A', 'start' => '2026-01-01', 'link' => ['zzz']]])],
    'unknown style key' => [fn () => Chart::make('x')->style(['behavior' => 'evil'])],
]);

it('shows a localized empty state by default and hides it when there is data', function () {
    $empty = Chart::make('e')->categoryField('l')->series([ChartSeries::make('v')])->toHtml();
    $filled = Chart::make('f')->categoryField('l')->series([ChartSeries::make('v')])->data([['l' => 'a', 'v' => 3]])->toHtml();
    $allNull = Chart::make('n')->categoryField('l')->series([ChartSeries::make('v')])->data([['l' => 'a', 'v' => null]])->toHtml();

    expect($empty)->toContain('data-chart-empty')->toContain('No data')
        ->and($empty)->not->toMatch('/data-chart-empty[^>]*role="status"\s+hidden/')
        ->and($filled)->toMatch('/data-chart-empty[^>]*hidden/')
        ->and($allNull)->not->toMatch('/data-chart-empty[^>]*hidden/');
});

it('lets the empty text be customised and waits for the source before showing it', function () {
    $this->actingAs(User::factory()->make(['id' => 1]));

    $custom = Chart::make('c')->categoryField('l')->series([ChartSeries::make('v')])
        ->emptyText('本月沒有訂單', '換個日期範圍試試')->toHtml();
    $remote = Chart::make('r')->categoryField('l')->series([ChartSeries::make('v')])
        ->linker('test')->source('example')->toHtml();

    expect($custom)->toContain('本月沒有訂單')->toContain('換個日期範圍試試')
        ->and($remote)->toMatch('/data-chart-empty[^>]*hidden/');
});

it('does not show an empty state for gantt or raw charts', function () {
    $gantt = Chart::gantt('g')->tasks([['id' => 'a', 'name' => 'A', 'start' => '2026-01-01']])->toHtml();
    $raw = Chart::make('raw')->rawConfig(['type' => 'XYChart'])->toHtml();

    expect($gantt)->not->toContain('data-chart-empty')->and($raw)->not->toContain('data-chart-empty');
});

it('accepts series shorthand and collections without ChartSeries boilerplate', function () {
    $spec = chartSpecFrom(
        Chart::make('s')->categoryField('l')
            ->series(['revenue' => '營收', 'orders'])
            ->data(collect([['l' => 'a', 'revenue' => 1, 'orders' => 2]]))
            ->toHtml(),
    );

    expect(array_column($spec['series'], 'key'))->toBe(['revenue', 'orders'])
        ->and($spec['series'][0]['name'])->toBe('營收');

    $html = Chart::make('g')->categoryField('l')->series(['v'])
        ->data((function () {
            yield ['l' => 'a', 'v' => 1];
        })())->toHtml();

    expect($html)->toContain('"l":"a"');
});

it('exposes reference lines, bands and date markers as explicit methods', function () {
    $spec = chartSpecFrom(
        Chart::make('m')->dateField('d')->series(['v'])->axis(2, 'B')
            ->markLine(100, '目標', '#16a34a')
            ->markBand(20, 60, '正常範圍')
            ->markDate('2026-03-01', '改版')
            ->markPeriod('2026-04-01', '2026-04-07', '促銷')
            ->numberFormat('#,###.##')
            ->title('營收', '近 90 天')
            ->toHtml(),
    );

    expect(array_column($spec['marks'], 'kind'))->toBe(['line', 'band', 'date', 'period'])
        ->and($spec['marks'][0])->toMatchArray(['value' => 100, 'label' => '目標', 'color' => '#16a34a', 'axis' => 1])
        ->and($spec['marks'][2]['value'])->toBe((int) Carbon::parse('2026-03-01')->valueOf())
        ->and($spec['numberFormat'])->toBe('#,###.##');
});

it('renders the visible title', function () {
    $html = Chart::make('t')->categoryField('l')->series(['v'])->title('營收', '近 90 天')->toHtml();

    expect($html)->toContain('cg-chart__title')->toContain('近 90 天');
});

it('rejects inconsistent marks', function (callable $make) {
    expect($make)->toThrow(InvalidArgumentException::class);
})->with([
    'band reversed' => [fn () => Chart::make('x')->markBand(5, 1)],
    'period reversed' => [fn () => Chart::make('x')->markPeriod('2026-02-01', '2026-01-01')],
    'bad mark colour' => [fn () => Chart::make('x')->markLine(1, null, 'red;x')],
    'long label' => [fn () => Chart::make('x')->markLine(1, str_repeat('a', 61))],
    'date mark without dateField' => [fn () => Chart::make('x')->categoryField('l')->series(['v'])->markDate('2026-01-01')->toHtml()],
    'y2 mark without y2 series' => [fn () => Chart::make('x')->categoryField('l')->series(['v'])->markLine(1, null, null, 2)->toHtml()],
    'mark on pie' => [fn () => Chart::make('x')->pie()->categoryField('l')->series(['v'])->markLine(1)->toHtml()],
    'bad number format' => [fn () => Chart::make('x')->numberFormat('<script>')],
    'empty text blank' => [fn () => Chart::make('x')->emptyText('  ')],
]);

it('hides the cursor on an empty chart unless asked to keep it', function () {
    $spec = fn (Chart $chart): array => chartSpecFrom($chart->toHtml());
    $base = fn () => Chart::make('c')->categoryField('l')->series(['v']);

    expect($spec($base())['emptyCursor'])->toBeFalse()
        ->and($spec($base()->cursorWhenEmpty())['emptyCursor'])->toBeTrue()
        ->and($spec($base()->cursorWhenEmpty(false))['emptyCursor'])->toBeFalse();
});

it('configures each native amCharts UI element separately, globally and per chart', function () {
    $base = fn () => Chart::make('z')->categoryField('l')->series(['v']);
    $options = fn (Chart $chart) => chartSpecFrom($chart->toHtml())['driverOptions']['amcharts'];

    expect($options($base()))->toBe(['zoomOutButton' => true, 'xAxisTooltip' => true, 'yAxisTooltip' => true, 'renderer' => 'svg']);

    config(['cg-components.chart.driver_options.amcharts.zoomOutButton' => false]);

    expect($options($base()))->toMatchArray(['zoomOutButton' => false, 'xAxisTooltip' => true, 'yAxisTooltip' => true])
        ->and($options($base()->zoomOutButton()))->toMatchArray(['zoomOutButton' => true])
        ->and($options($base()->axisTooltips(y: false)))->toMatchArray(['zoomOutButton' => false, 'xAxisTooltip' => true, 'yAxisTooltip' => false])
        ->and(chartSpecFrom($base()->driver('chartjs')->toHtml())['driverOptions'] ?? null)->toBeNull();
});

it('chooses the amCharts renderer from config or per chart and rejects anything else', function () {
    $base = fn () => Chart::make('r')->categoryField('l')->series(['v']);
    $renderer = fn (Chart $chart) => chartSpecFrom($chart->toHtml())['driverOptions']['amcharts']['renderer'];

    expect($renderer($base()))->toBe('svg')
        ->and($renderer($base()->renderer('canvas')))->toBe('canvas');

    config(['cg-components.chart.driver_options.amcharts.renderer' => 'canvas']);

    expect($renderer($base()))->toBe('canvas')
        ->and($renderer($base()->renderer('svg')))->toBe('svg')
        ->and(fn () => $base()->renderer('webgl'))->toThrow(InvalidArgumentException::class, 'canvas 或 svg');

    config(['cg-components.chart.driver_options.amcharts.renderer' => 'webgl']);

    expect(fn () => $base()->toHtml())->toThrow(InvalidArgumentException::class, 'webgl');
});

it('shows hovered values in the legend only when asked, and turns the legend on for it', function () {
    $base = fn () => Chart::make('lv')->categoryField('l')->series(['v']);
    $spec = fn (Chart $chart) => chartSpecFrom($chart->toHtml());

    expect($spec($base()))->not->toHaveKey('legendValues')
        ->and($spec($base()->legend(false)->legendValues())['legendValues'])->toBeTrue()
        ->and($spec($base()->legend(false)->legendValues())['legend'])->toBeTrue()
        ->and($spec($base()->legendValues()->legend(false)))->not->toHaveKey('legendValues')
        ->and($spec($base()->legendValues()->legendValues(false)))->not->toHaveKey('legendValues')
        ->and($base()->legendValues()->driver('chartjs')->unsupported())->toContain('legend:values');
});

it('offers a standalone interactive html export where the driver supports it', function () {
    $chart = fn () => Chart::make('html-export')->categoryField('l')->series(['v'])->exportable(['svg', 'html'], 'sales');
    $html = $chart()->toHtml();

    expect(chartSpecFrom($html)['export']['formats'])->toBe(['svg', 'html'])
        ->and($html)->toContain('data-chart-export="html"')
        ->and($html)->toContain('HTML（互動）')
        ->and(Chart::make('all')->series(['v'])->exportable()->unsupported())->toBe([])
        ->and($chart()->driver('chartjs')->unsupported())->toContain('export:html');
});
