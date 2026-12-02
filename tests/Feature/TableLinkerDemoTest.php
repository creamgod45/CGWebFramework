<?php

use App\Component\Table\Column;
use App\Component\Table\Table;
use App\Http\Controllers\TableDemoController;
use App\Http\LinkerComponents\TableDemoStatefulLinker;
use App\Http\LinkerComponents\TableDemoStatelessLinker;
use App\Models\User;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\StatelessLinkerToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('cg-components.showcase.enabled', true);
    Cache::store()->clear();
    $this->user = User::factory()->create();
});

/** @return list<string> 片段中訂單列的順序 */
function linkerDemoRowKeys(string $html): array
{
    preg_match_all('/<tr[^>]*data-row-key="([^"]+)"/', $html, $matches);

    return $matches[1];
}

/** 從 render.fragment 動作取出參數，交給 render-blade 會用的 controller 渲染。 */
function linkerDemoFragment(array $pipeline): string
{
    $action = collect($pipeline)->firstWhere('fn', 'render.fragment');

    return app(TableDemoController::class)->renderCallSafely($action['args']['params'] ?? [])->render();
}

it('marks a table for linker navigation and keeps links usable without javascript', function () {
    $html = Table::make([Column::make('n')->sortable()])
        ->records([['n' => 2], ['n' => 1], ['n' => 3]])
        ->paginate(2)
        ->queryStringIdentifier('live')
        ->linkerNavigation('navigate', ['mode' => 'demo'])
        ->request(Request::create('/reports?live[sort]=n'))
        ->toHtml();

    expect($html)->toContain('data-table-linker="navigate"')
        ->toContain('data-table-linker-extra="{&quot;mode&quot;:&quot;demo&quot;}"')
        ->toContain('data-table-url="http://localhost/reports?live%5Bsort%5D=n&amp;live%5Bdirection%5D=asc"')
        // 分頁連結以表格自己的 request 為基準，不是當下處理請求的端點。
        ->toContain('href="http://localhost/reports?live%5Bsort%5D=n&amp;live%5Bdirection%5D=asc&amp;live_page=2"');

    expect(fn () => Table::make([Column::make('n')])->linkerNavigation('bad-name'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Table::make([Column::make('n')])->linkerNavigation('navigate', ['query' => 'x']))->toThrow(InvalidArgumentException::class)
        ->and(Table::make([Column::make('n')])->records([])->linkerNavigation(null)->toHtml())->not->toContain('data-table-linker');
});

it('asks guests to log in and mounts both linker tables for signed in users', function () {
    $this->get('/table-demo')
        ->assertOk()
        ->assertSee('Linker 端點需要登入')
        ->assertDontSee('data-linker="tableDemoStateful"', false);

    $html = $this->actingAs($this->user)->get('/table-demo')->assertOk()->getContent();

    expect(TableDemoStatelessLinker::mode())->toBe(LinkerMode::Stateless)
        ->and($html)->toContain('data-linker="tableDemoStateless"')->toContain('data-linker-mode="stateless"')
        ->and($html)->toContain('data-linker="tableDemoStateful"')->toContain('data-linker-instance=')
        ->and($html)->toContain('id="table-demo-stateless"')->toContain('id="table-demo-stateful"')
        ->and(substr_count($html, 'data-render-auto'))->toBeGreaterThanOrEqual(2);
});

it('renders linker table fragments from an untrusted query string', function () {
    $controller = app(TableDemoController::class);

    $sorted = $controller->renderCallSafely(['mode' => 'stateless', 'query' => 'stateless[sort]=price&stateless[direction]=desc'])->render();
    $ignored = $controller->renderCallSafely(['mode' => 'stateful', 'query' => 'stateful[sort]=secret&stateful[per_page]=9999'])->render();

    expect($sorted)->toContain('data-table-linker="navigate"')->toContain('訂單（Stateless Linker）')
        ->and(linkerDemoRowKeys($sorted)[0])->toBe('SO-1004')
        // 未宣告的排序欄位與每頁筆數一律退回預設。
        ->and(array_slice(linkerDemoRowKeys($ignored), 0, 2))->toBe(['SO-1001', 'SO-1002'])
        ->and(count(linkerDemoRowKeys($ignored)))->toBe(8);

    expect(fn () => $controller->renderCallSafely(['mode' => 'other']))->toThrow(NotFoundHttpException::class)
        ->and(fn () => $controller->renderCallSafely(['mode' => 'stateless', 'query' => str_repeat('a', 2001)]))->toThrow(HttpException::class);

    config()->set('cg-components.showcase.enabled', false);

    expect(fn () => $controller->renderCallSafely(['mode' => 'stateless']))->toThrow(NotFoundHttpException::class);
});

it('re-renders the stateless table from the query each call carries', function () {
    $url = StatelessLinkerToken::issue(TableDemoStatelessLinker::$alias, $this->user->id);

    $response = $this->actingAs($this->user)
        ->withHeader('referer', route('table-demo'))
        ->postJson($url, ['method' => 'navigate', 'args' => ['query' => 'stateless[sort]=qty&stateless[direction]=desc']])
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('data.statelessQuery', 'stateless[sort]=qty&stateless[direction]=desc');

    $action = collect($response->json('pipeline'))->firstWhere('fn', 'render.fragment');

    expect($action['args']['target'])->toBe('#table-demo-stateless')
        ->and($action['args']['params'])->toBe(['mode' => 'stateless', 'query' => 'stateless[sort]=qty&stateless[direction]=desc'])
        ->and(linkerDemoRowKeys(linkerDemoFragment($response->json('pipeline')))[0])->toBe('SO-1002');

    $this->actingAs($this->user)
        ->withHeader('referer', route('table-demo'))
        ->postJson($url, ['method' => 'navigate', 'args' => ['query' => str_repeat('a', 2001)]])
        ->assertJsonPath('kind', 'validation');
});

it('remembers the stateful table state and history on the server', function () {
    $html = $this->actingAs($this->user)->get('/table-demo')->getContent();
    preg_match('/data-linker="tableDemoStateful"\s+data-linker-instance="([^"]+)"\s+data-linker-rev="(\d+)"/', $html, $mount);
    expect($mount)->not->toBeEmpty();

    $rev = (int) $mount[2];
    $call = function (string $method, array $args = []) use ($mount, &$rev) {
        $response = $this->actingAs($this->user)
            ->withHeader('referer', route('table-demo'))
            ->postJson(route('linker.call'), [
                'component' => TableDemoStatefulLinker::$alias,
                'instance' => $mount[1],
                'method' => $method,
                'rev' => $rev,
                'args' => $args,
            ])
            ->assertOk()
            ->assertJsonPath('ok', true);

        $rev = (int) $response->json('rev');

        return $response;
    };

    $call('navigate', ['query' => 'stateful[sort]=price&stateful[direction]=asc']);
    $page2 = $call('navigate', ['query' => 'stateful[sort]=price&stateful[direction]=asc&stateful_page=2']);

    expect($page2->json('data.statefulSteps'))->toBe(2)
        ->and($page2->json('data.statefulCanGoBack'))->toBeTrue();

    // 不帶任何參數：伺服器依自己記得的狀態重畫。
    $refresh = $call('refresh');
    expect($refresh->json('data.statefulQuery'))->toBe('stateful[sort]=price&stateful[direction]=asc&stateful_page=2')
        ->and(collect($refresh->json('pipeline'))->firstWhere('fn', 'render.fragment')['args']['params']['query'])
        ->toBe('stateful[sort]=price&stateful[direction]=asc&stateful_page=2');

    $back = $call('back');
    expect($back->json('data.statefulQuery'))->toBe('stateful[sort]=price&stateful[direction]=asc')
        ->and($back->json('data.statefulSteps'))->toBe(1)
        ->and(linkerDemoRowKeys(linkerDemoFragment($back->json('pipeline')))[0])->toBe('SO-1003');

    $call('back');
    $first = $call('back');
    expect($first->json('data.statefulQuery'))->toBe('（預設狀態）')
        ->and(collect($first->json('pipeline'))->pluck('fn'))->toContain('ui.toast');

    $reset = $call('reset');
    expect($reset->json('data.statefulQuery'))->toBe('（預設狀態）');
});
