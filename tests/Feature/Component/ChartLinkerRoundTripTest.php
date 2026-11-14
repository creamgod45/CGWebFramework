<?php

use App\Attributes\Linker\Computable;
use App\Attributes\Linker\Validate;
use App\Component\Chart\Chart;
use App\Component\Chart\ChartSeries;
use App\Http\LinkerComponents\LinkerComponent;
use App\Models\User;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\LinkerRegistry;
use App\Support\Linker\LinkerResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

/**
 * Chart 的 source()／refresh()／syncZoom(call:) 實際會打到伺服器的那兩條呼叫：
 * 前端 callLinker() 送 {method, args}，回來的 data 交給 extractPayload()。
 * 這裡用簽名後的 stateless 端點走一遍，確認往返格式前後端對得上。
 */
final class ChartRoundTripLinker extends LinkerComponent
{
    public static string $alias = 'chartRoundTrip';

    public static function mode(): LinkerMode
    {
        return LinkerMode::Stateless;
    }

    #[Computable]
    #[Validate(['range' => 'nullable|string|max:8'])]
    public function load(array $args): LinkerResponse
    {
        return $this->ok(['chart' => [
            'rows' => [['label' => 'a', 'v' => 1], ['label' => 'b', 'v' => 2]],
            'range' => $args['range'] ?? null,
        ]]);
    }

    #[Computable]
    #[Validate(['group' => 'required|string|max:64', 'start' => 'required|numeric|between:0,1', 'end' => 'required|numeric|between:0,1'])]
    public function saveZoom(array $args): LinkerResponse
    {
        Cache::put('chart-zoom:'.$args['group'], [$args['start'], $args['end']], 60);

        return $this->ok(['saved' => true]);
    }
}

beforeEach(function () {
    LinkerRegistry::flush();
    LinkerRegistry::register(ChartRoundTripLinker::$alias, ChartRoundTripLinker::class);
});

afterEach(fn () => LinkerRegistry::flush());

function chartRoundTripHtml(User $user): string
{
    test()->actingAs($user);

    return Chart::make('rt')
        ->categoryField('label')
        ->series([ChartSeries::make('v')])
        ->stateless('chartRoundTrip')
        ->source('load', ['range' => '7d'])
        ->refresh(30)
        ->syncZoom('dash', 'saveZoom')
        ->toHtml();
}

function chartRoundTripUrl(string $html): string
{
    preg_match('/data-linker-url="([^"]+)"/', $html, $matches);

    return html_entity_decode($matches[1], ENT_QUOTES);
}

it('refresh source call returns rows the front end can consume', function () {
    $user = User::factory()->create();
    $html = chartRoundTripHtml($user);

    expect($html)->toContain('data-chart-source="load"')
        ->and($html)->toContain('data-chart-source-args');

    $this->actingAs($user)
        ->postJson(chartRoundTripUrl($html), ['method' => 'load', 'args' => ['range' => '7d']])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('data.chart.rows.1.v', 2)
        ->assertJsonPath('data.chart.range', '7d');
});

it('zoom sync call persists the range on the server and rejects out-of-bounds values', function () {
    $user = User::factory()->create();
    $url = chartRoundTripUrl(chartRoundTripHtml($user));

    $this->actingAs($user)
        ->postJson($url, ['method' => 'saveZoom', 'args' => ['group' => 'dash', 'start' => 0.25, 'end' => 0.75]])
        ->assertOk()
        ->assertJsonPath('data.saved', true);

    expect(Cache::get('chart-zoom:dash'))->toBe([0.25, 0.75]);

    $this->actingAs($user)
        ->postJson($url, ['method' => 'saveZoom', 'args' => ['group' => 'dash', 'start' => 0.1, 'end' => 9]])
        ->assertJsonPath('ok', false)
        ->assertJsonPath('kind', 'validation');

    expect(Cache::get('chart-zoom:dash'))->toBe([0.25, 0.75]);
});
