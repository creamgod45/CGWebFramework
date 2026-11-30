<?php

/*
 * 預算的編輯 / 刪除：列上的「編輯」→ edit 填表單並開視窗 → update 存檔、重畫列表、關視窗。
 */

use App\Http\LinkerComponents\BudgetLinker;
use App\Models\Budget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['linker.store' => null]);

    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    regressionRenderContext();

    $this->budget = Budget::create([
        'year' => '2026', 'mouth' => '03', 'threshold' => '100', 'value' => '40', 'user_id' => $this->user->id,
    ]);
});

function budgetPipeline(string $method, array $args, int $userId): array
{
    return (new BudgetLinker)->dispatch($method, $args, $userId)->toArray();
}

/** @return array<string, mixed> key => value，只收 state.set */
function budgetStateWrites(array $response): array
{
    return collect($response['pipeline'] ?? [])
        ->where('fn', 'state.set')
        ->mapWithKeys(fn ($step) => [$step['args']['key'] => $step['args']['value']])
        ->all();
}

it('edit fills the form state, then opens the modal', function () {
    $response = budgetPipeline('edit', ['id' => $this->budget->id], $this->user->id);
    $steps = collect($response['pipeline'])->where('fn', 'state.set')->values();

    expect($response['ok'])->toBeTrue()
        ->and($steps->pluck('args.scope')->unique()->all())->toBe([BudgetLinker::SCOPE])
        ->and(budgetStateWrites($response))->toBe([
            'edit.id' => $this->budget->id,
            'edit.mouth' => '2026-03',
            'edit.budget_threshold' => '100',
            'edit.budget_value' => '40',
            BudgetLinker::EDIT_MODAL => true,
        ])
        // 先填再開：開視窗是最後一步
        ->and($steps->last()['args']['key'])->toBe(BudgetLinker::EDIT_MODAL);
});

it('update saves, redraws the list and closes the modal', function () {
    $response = budgetPipeline('update', [
        'id' => $this->budget->id,
        'mouth' => '2027-12',
        'budget_threshold' => '200',
        'budget_value' => '150',
    ], $this->user->id);

    $this->budget->refresh();

    expect($response['ok'])->toBeTrue()
        ->and([$this->budget->year, $this->budget->mouth, $this->budget->threshold, $this->budget->value])
        ->toBe(['2027', '12', '200', '150'])
        ->and(collect($response['pipeline'])->pluck('fn')->all())->toBe(['dom.repeat', 'state.set', 'ui.toast'])
        ->and(budgetStateWrites($response))->toBe([BudgetLinker::EDIT_MODAL => false]);
});

it('update rejects a bad month', function () {
    $response = budgetPipeline('update', [
        'id' => $this->budget->id, 'mouth' => '2027-13', 'budget_threshold' => '1',
    ], $this->user->id);

    expect($response['ok'])->toBeFalse()
        ->and($response['kind'])->toBe('validation')
        ->and($response['errors'])->toHaveKey('mouth');
});

it('delete removes the row and redraws the list', function () {
    $response = budgetPipeline('delete', ['id' => $this->budget->id], $this->user->id);

    expect($response['ok'])->toBeTrue()
        ->and(Budget::count())->toBe(0)
        ->and(collect($response['pipeline'])->firstWhere('fn', 'dom.repeat')['args']['items']['total'])->toBe(0);
});

it('cannot edit, update or delete another user\'s budget', function () {
    $other = User::factory()->create();
    $foreign = Budget::create(['year' => '2026', 'mouth' => '01', 'threshold' => '1', 'value' => '1', 'user_id' => $other->id]);

    foreach ([
        ['edit', ['id' => $foreign->id]],
        ['update', ['id' => $foreign->id, 'mouth' => '2026-02', 'budget_threshold' => '9', 'budget_value' => '9']],
        ['delete', ['id' => $foreign->id]],
    ] as [$method, $args]) {
        $response = budgetPipeline($method, $args, $this->user->id);

        expect($response['ok'])->toBeFalse($method)
            ->and($response['kind'])->toBe('service');
    }

    expect($foreign->fresh()->threshold)->toBe('1');
});

it('renders one edit modal with state-bound CG fields inside the table scope', function () {
    $html = $this->get(route('budget.index'))->assertOk()->getContent();

    expect(substr_count($html, 'data-modal="'.BudgetLinker::EDIT_MODAL.'"') + substr_count($html, 'data-modal-key="'.BudgetLinker::EDIT_MODAL.'"'))
        ->toBeGreaterThanOrEqual(1)
        ->and($html)->toContain('data-state-bind="edit.mouth"')
        ->toContain('data-state-bind="edit.id"')
        ->toContain('type="month"');

    // 視窗在 #budget-table 的 renderObject 裡（state 以最近的祖先為準）
    $tableAt = strpos($html, 'id="budget-table"');
    $modalAt = strpos($html, 'data-state-bind="edit.mouth"');
    expect($tableAt)->toBeLessThan($modalAt);

    // 參考列裡沒有視窗
    preg_match('#<tr class="hidden" data-linker-ref-dom="budget">(.*?)</tr>#s', $html, $ref);
    expect($ref[1])->not->toContain('cg-modal');
});
