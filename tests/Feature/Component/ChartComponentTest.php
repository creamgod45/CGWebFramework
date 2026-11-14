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
        ->and($spec['merge']['chart']['paddingTop'])->toBe(12)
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
    $this->actingAs(User::factory()->make(["id" => 1]));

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

    expect($spec['type'])->toBe('raw')->and($spec['raw']['type'])->toBe('XYChart');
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
