<?php

use App\Http\Controllers\RenderBladeController;
use App\Http\Controllers\TableDemoController;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| renderBlade 渲染 Table
|--------------------------------------------------------------------------
| 走真正的 POST /{prefix}/render：一次性 token、RenderBladeRequest 驗證、
| renderCallSafely、HTML 壓縮與指紋，確認 Table 片段在這條路上能正常渲染，
| 而且產生的連結、Linker 屬性都指向頁面本身，不是 render 端點。
*/

beforeEach(function (): void {
    config()->set('cg-components.showcase.enabled', true);
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
});

function renderTable(string $key, array $params, array $extra = []): TestResponse
{
    return test()->postJson(route('renderBlade'), array_merge([
        'name' => TableDemoController::class,
        'method' => 'components',
        'target' => '#'.(TableDemoController::TARGETS[$params['mode'] ?? ''] ?? 'table-demo-stateless'),
        'params' => $params,
        'url' => route('table-demo'),
        'key' => $key,
    ], $extra));
}

/** @return list<string> */
function renderedRowKeys(string $html): array
{
    preg_match_all('/<tr[^>]*data-row-key="([^"]+)"/', $html, $matches);

    return $matches[1];
}

/** 頁面 meta 發出的一次性 token，跟瀏覽器拿到的是同一個。 */
function pageRenderToken(): string
{
    $html = test()->get(route('table-demo'))->assertOk()->getContent();
    preg_match('/<meta name="render-token" content="([^"]+)"/', $html, $match);

    expect($match)->not->toBeEmpty();

    return $match[1];
}

it('renders the table fragment through the render-blade endpoint with the token from the page', function () {
    $response = renderTable(pageRenderToken(), ['mode' => 'stateless'])->assertOk();
    $html = (string) $response->json('html');

    expect($response->json('target'))->toBe('#table-demo-stateless')
        ->and($response->json('key'))->toBeString()->not->toBeEmpty()
        ->and($html)->toContain('data-component="table"')
        ->toContain('訂單（Stateless Linker）')
        ->toContain('data-table-linker="navigate"')
        // 工具列、彙總列與分頁都在同一個片段裡。
        ->toContain('data-table-state-form')
        ->toContain('cg-table__summary')
        ->toContain('rel="next"')
        ->and(renderedRowKeys($html))->toBe(['SO-1001', 'SO-1002', 'SO-1003', 'SO-1004', 'SO-1005', 'SO-1006', 'SO-1007', 'SO-1008']);
});

it('applies the query string and points links at the page instead of the render endpoint', function () {
    $this->withSession([RenderBladeController::key() => ['t1', 't2']]);

    $page1 = (string) renderTable('t1', [
        'mode' => 'stateful',
        'query' => 'stateful[sort]=price&stateful[direction]=desc',
    ])->assertOk()->json('html');
    $html = (string) renderTable('t2', [
        'mode' => 'stateful',
        'query' => 'stateful[sort]=price&stateful[direction]=desc&stateful_page=2',
    ])->assertOk()->json('html');

    $endpoint = parse_url(route('renderBlade'), PHP_URL_PATH);

    expect(renderedRowKeys($page1)[0])->toBe('SO-1004')
        ->and(renderedRowKeys($html))->toHaveCount(8)
        // 第二頁與第一頁沒有重複的列：頁碼確實從 query 讀到，而不是退回第一頁。
        ->and(array_intersect(renderedRowKeys($page1), renderedRowKeys($html)))->toBe([])
        ->and($html)->toContain('aria-current="page"')
        // 分頁、排序連結與 data-table-url 都以 /table-demo 為基準。
        ->and($html)->toContain('href="'.e(route('table-demo')).'?stateful%5Bsort%5D=price&amp;stateful%5Bdirection%5D=desc&amp;stateful_page=1"')
        ->and($html)->toContain('data-table-url="'.e(route('table-demo')).'?')
        ->and($html)->not->toContain($endpoint);
});

it('chains renders with the rotated token and rejects a reused one', function () {
    $this->withSession([RenderBladeController::key() => ['seed-token']]);

    $first = renderTable('seed-token', ['mode' => 'stateless'])->assertOk();
    $second = renderTable($first->json('key'), ['mode' => 'stateful'])->assertOk();

    expect($second->json('html'))->toContain('訂單（Stateful Linker）');

    // 同一個 token 第二次送出一定失敗：這就是前端必須排隊取用 token 的原因。
    renderTable('seed-token', ['mode' => 'stateless'])->assertStatus(422);
});

it('answers unchanged when the same table state is rendered again', function () {
    $this->withSession([RenderBladeController::key() => ['seed-token']]);

    $first = renderTable('seed-token', ['mode' => 'stateless', 'query' => 'stateless[search]=SO-100'])->assertOk();
    $second = renderTable($first->json('key'), ['mode' => 'stateless', 'query' => 'stateless[search]=SO-100'], [
        'fingerprint' => $first->json('fingerprint'),
    ])->assertOk();
    $changed = renderTable($second->json('key'), ['mode' => 'stateless', 'query' => 'stateless[search]=SO-101'], [
        'fingerprint' => $first->json('fingerprint'),
    ])->assertOk();

    expect(renderedRowKeys((string) $first->json('html')))->toHaveCount(8)
        ->and($second->json('unchanged'))->toBeTrue()
        ->and($second->json('html'))->toBeNull()
        ->and(renderedRowKeys((string) $changed->json('html')))->toBe(['SO-1010', 'SO-1011', 'SO-1012', 'SO-1013', 'SO-1014', 'SO-1015', 'SO-1016', 'SO-1017']);
});

it('rejects unknown modes, oversized queries and a disabled showcase', function () {
    $this->withSession([RenderBladeController::key() => ['t1', 't2', 't3', 't4']]);

    renderTable('t1', ['mode' => 'other'])->assertNotFound();
    // render-blade 本身限制每個參數 2048 字；Table 片段再收緊到 2000。
    renderTable('t2', ['mode' => 'stateless', 'query' => str_repeat('a', 2049)])->assertStatus(422);
    renderTable('t3', ['mode' => 'stateless', 'query' => str_repeat('a', 2001)])->assertStatus(422);

    config()->set('cg-components.showcase.enabled', false);
    renderTable('t4', ['mode' => 'stateless'])->assertNotFound();
});
