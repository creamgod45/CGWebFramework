<?php

/*
 * budget 表單送出後 render.fragment 重畫 #budget-table。
 *
 * 曾經壞過：BudgetController 的 in_array 參數順序反了，任何 mode 都 abort(404)，
 * 前端只看到「renderBlade HTTP 404」。
 */

use App\Http\Controllers\BudgetController;
use App\Http\Controllers\RenderBladeController;
use App\Http\LinkerComponents\BudgetLinker;
use App\Http\Requests\RenderBladeRequest;
use App\Models\Budget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['linker.store' => null, 'app.render_blade' => true]);

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    regressionRenderContext();
});

function renderBudgetFragment(array $params): string
{
    $request = RenderBladeRequest::createFrom(Request::create('http://localhost/render-blade', 'POST', [
        'name' => BudgetController::class,
        'method' => 'components',
        'target' => '#budget-table',
        'params' => $params,
        'key' => RenderBladeController::issue(),
    ]));
    $request->setContainer(app());
    $request->setLaravelSession(app('request')->session());
    app()->instance('request', $request);
    $request->validateResolved();

    return app(RenderBladeController::class)->renderBlade($request)->getData(true)['html'];
}

it('create stores year and month and sends only data for dom.repeat', function () {
    $response = (new BudgetLinker)->dispatch('create', [
        'mouth' => '2026-02',
        'budget_threshold' => '100',
        'budget_value' => '50',
    ], $this->user->id)->toArray();

    $budget = Budget::sole();

    expect($response['ok'] ?? null)->toBeTrue()
        ->and($budget->year)->toBe('2026')
        ->and($budget->mouth)->toBe('02');

    $repeat = collect($response['pipeline'])->firstWhere('fn', 'dom.repeat');

    expect($repeat)->not->toBeNull()
        ->and($repeat['args']['ref'])->toBe('budget')
        ->and($repeat['args']['items']['total'])->toBe(1)
        ->and($repeat['args']['items'])->not->toHaveKey('links')
        ->and(json_encode($repeat))->not->toContain('<');
});

it('show lists only the current user\'s budgets', function () {
    Budget::create(['year' => '2026', 'mouth' => '01', 'value' => '1', 'threshold' => '1', 'user_id' => $this->user->id]);
    Budget::create(['year' => '2026', 'mouth' => '01', 'value' => '1', 'threshold' => '1', 'user_id' => User::factory()->create()->id]);

    $response = (new BudgetLinker)->dispatch('show', [], $this->user->id)->toArray();
    $repeat = collect($response['pipeline'])->firstWhere('fn', 'dom.repeat');

    expect($repeat['args']['items']['total'])->toBe(1);
});

it('renders the results fragment instead of 404', function () {
    $html = renderBudgetFragment(['mode' => 'results', 'keyword' => '']);

    expect($html)->toContain('<table class="budget-table">')
        // id 在外層容器：components 模式換的是 target 的內容，table 不能再帶同一個 id
        ->not->toContain('id="budget-table"');
});

it('still rejects unknown modes', function () {
    renderBudgetFragment(['mode' => 'nope']);
})->throws(NotFoundHttpException::class);

it('embeds the first page as an escaped JSON seed on page load', function () {
    Budget::create([
        'year' => '2026', 'mouth' => '01', 'value' => '</script><script>alert(1)</script>',
        'threshold' => '1', 'user_id' => $this->user->id,
    ]);

    $html = $this->get(route('budget.index'))->assertOk()->getContent();

    preg_match('#<script type="application/json" data-linker-ref-seed="budget">(.*?)</script>#s', $html, $match);

    expect($match)->not->toBeEmpty()
        ->and($match[1])->not->toContain('<')
        ->and(json_decode($match[1], true)['data'][0]['value'])->toBe('</script><script>alert(1)</script>')
        ->and(json_decode($match[1], true)['total'])->toBe(1);
});

it('pre-hides the empty row only when the seed has rows', function () {
    $empty = '#<tr class="budget-empty" data-linker-ref-empty="budget"([^>]*)>#';

    preg_match($empty, $this->get(route('budget.index'))->getContent(), $match);
    expect($match[1])->not->toContain('hidden');

    Budget::create(['year' => '2026', 'mouth' => '01', 'value' => '1', 'threshold' => '1', 'user_id' => $this->user->id]);

    preg_match($empty, $this->get(route('budget.index'))->getContent(), $match);
    expect($match[1])->toContain('hidden');
});
