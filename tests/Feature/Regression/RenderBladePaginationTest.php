<?php

/*
 * 原 scripts/render-blade-pagination-check.php。
 *
 * 重畫過的片段裡，分頁連結要指回目標頁，而且點擊由 renderBlade 接管。
 * 壞掉的症狀很難從模板看出來，因為第一次載入是對的；只有片段經過 render-blade
 * 重畫後，連結才會變成 /render-blade?page=2 —— 點下去是 GET /render-blade → 405。
 * 所以驗的是「透過 render-blade 端點渲染出來的 HTML」，不是模板本身。
 */

use App\Http\Controllers\IssueController;
use App\Http\Controllers\RenderBladeController;
use App\Http\LinkerComponents\IssueLinker;
use App\Http\Requests\RenderBladeRequest;
use App\Models\Issue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['linker.store' => null, 'app.render_blade' => true, 'issue.per_page' => 1]);

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    regressionRenderContext();

    // 每頁一筆：兩張單就有第二頁
    $linker = IssueLinker::mountNew($this->user->id);

    foreach (['分頁檢查甲', '分頁檢查乙'] as $subject) {
        $linker->dispatch('save', [
            'subject' => $subject,
            'description' => '分頁檢查用',
            'product' => 'core',
            'category' => 'bug',
            'customer_id' => null,
            'files' => '',
        ], $this->user->id);
    }

    expect(Issue::where('user_id', $this->user->id)->count())->toBe(2);
});

/** 走真正的端點：驗證 → 消耗 token → 渲染 */
function renderIssueFragment(?string $url, array $params = ['mode' => 'results']): string
{
    $request = RenderBladeRequest::createFrom(Request::create('http://localhost/render-blade', 'POST', array_filter([
        'name' => IssueController::class,
        'method' => 'components',
        'target' => '#issue-list-results',
        'params' => $params,
        'url' => $url,
        'key' => RenderBladeController::issue(),
    ], fn ($value) => $value !== null)));

    $request->setContainer(app());
    $request->setLaravelSession(app('request')->session());
    app()->instance('request', $request);
    $request->validateResolved();

    return app(RenderBladeController::class)->renderBlade($request)->getData(true)['html'];
}

it('points pagination links at the target page, not the render-blade endpoint', function () {
    $html = renderIssueFragment('http://localhost/issue/index?page=2');

    preg_match_all('/href="([^"]*page=[^"]*)"/i', $html, $matches);
    $links = implode(' ', array_unique($matches[1]));

    expect($matches[1])->not->toBeEmpty('模板沒有輸出 page 連結')
        ->and($links)->not->toContain('render-blade')
        ->toContain('/issue/index?')
        // 沒填的篩選不該出現在網址裡（bridgeFilters 過濾空值）
        ->and(preg_match('/[?&](keyword|status|product)=(&|$)/', $links))->toBe(0)
        ->and(Paginator::resolveCurrentPage())->toBe(2);
});

it('lets renderBlade take over clicks while keeping real hrefs', function () {
    $html = renderIssueFragment('http://localhost/issue/index?page=2');

    expect($html)->toContain('data-cg-event="renderBlade"')
        ->toContain('data-render-target="#issue-list-results"')
        ->toContain('cg-pager')
        ->and(preg_match('/data-param-page="\d+"/', $html))->toBe(1);
});

it('only restyles links when no render target is given', function () {
    $plain = View::make('components.pagination.render-blade', [
        'paginator' => Issue::where('user_id', $this->user->id)->paginate(1),
    ])->render();

    expect($plain)->not->toContain('data-cg-event')
        ->toContain('cg-pager')
        ->toContain('page=');
});

it('prefers params.page over the ?page= in the url', function () {
    renderIssueFragment('http://localhost/issue/index?page=2', ['mode' => 'results', 'page' => '1']);

    expect(Paginator::resolveCurrentPage())->toBe(1);
});

it('always sends the url from the frontend and replaces the default paginator view', function () {
    expect(regressionSource('resources/js/renderBlade.js'))
        ->toContain("body.append('url', String(config.url || window.location.href))")
        ->and(Paginator::$defaultView)->toBe('components.pagination.render-blade');
});
