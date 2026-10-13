<?php

use App\Http\Controllers\RenderBladeController;
use App\Http\Controllers\WarehouseController;
use App\Http\LinkerComponents\WarehouseLinker;
use App\Models\InventoryProduct;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Support\Linker\LinkerResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| 倉儲頁：先骨架、再資料
|--------------------------------------------------------------------------
| GET 頁面只回骨架，不碰倉儲資料表；資料由 @renderAuto 走 render-blade 取回，
| 之後的篩選 / 入庫 / 盤點走 WarehouseLinker，只重畫 results。
*/

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->warehouse = Warehouse::factory()->create(['code' => 'TPE-01', 'name' => '台北中央倉']);
    $this->product = InventoryProduct::factory()->create(['sku' => 'CG-ROUTER-X1', 'name' => '邊緣路由器']);
    $this->stock = WarehouseStock::factory()->create([
        'warehouse_id' => $this->warehouse->id,
        'inventory_product_id' => $this->product->id,
        'batch_number' => 'LOT-A',
        'quantity' => 20,
        'reserved_quantity' => 5,
    ]);
});

const WAREHOUSE_TABLES = ['warehouses', 'inventory_products', 'warehouse_stocks', 'stock_movements', 'material_requests', 'production_orders'];

function warehouseQueries(callable $request): array
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request();
    DB::disableQueryLog();

    return collect(DB::getQueryLog())->pluck('query')
        ->filter(fn (string $sql) => collect(WAREHOUSE_TABLES)->contains(fn ($table) => str_contains($sql, $table)))
        ->values()->all();
}

it('serves skeleton pages without touching warehouse tables', function (string $route, string $mode) {
    $response = null;

    $queries = warehouseQueries(function () use (&$response, $route) {
        $response = $this->get(route($route));
    });

    $response->assertOk()
        ->assertSee('data-render-auto', false)
        ->assertSee('data-param-mode="'.$mode.'"', false)
        ->assertSee('資料載入中', false)
        ->assertDontSee('CG-ROUTER-X1');

    expect($queries)->toBe([]);
})->with([
    ['warehouse.index', 'dashboard'],
    ['warehouse.inventory', 'inventory'],
    ['warehouse.movements', 'movements'],
]);

it('carries sanitized query filters into the auto-render params', function () {
    $this->get(route('warehouse.inventory', ['warehouse' => $this->warehouse->id, 'q' => ' router ']))
        ->assertOk()
        ->assertSee('data-param-warehouse="'.$this->warehouse->id.'"', false)
        ->assertSee('data-param-q="router"', false);

    $this->get(route('warehouse.movements', ['warehouse' => 'abc', 'type' => 'bogus']))
        ->assertOk()
        ->assertDontSee('data-param-warehouse', false)
        ->assertDontSee('data-param-type', false);
});

it('mounts a stateless linker on pages with interactions only', function () {
    $this->get(route('warehouse.inventory'))->assertSee('data-linker-mode="stateless"', false);
    $this->get(route('warehouse.movements'))->assertSee('data-linker-mode="stateless"', false);
    $this->get(route('warehouse.index'))->assertDontSee('data-linker-mode', false);
});

it('renders each data fragment through renderCallSafely', function () {
    $controller = app(WarehouseController::class);

    expect($controller->renderCallSafely(['mode' => 'dashboard'])->render())
        ->toContain('可用庫存')->toContain('最新庫存異動');

    expect($controller->renderCallSafely(['mode' => 'inventory'])->render())
        ->toContain('warehouse-receive-form')
        ->toContain('id="warehouse-inventory-results"')
        ->toContain('CG-ROUTER-X1');

    expect($controller->renderCallSafely(['mode' => 'inventory-results', 'q' => 'nothing-matches'])->render())
        ->not->toContain('warehouse-receive-form')
        ->toContain('目前沒有符合條件的庫存');

    expect($controller->renderCallSafely(['mode' => 'movements'])->render())
        ->toContain('id="warehouse-movements-results"');
});

it('rejects guests and unknown fragment modes', function () {
    $controller = app(WarehouseController::class);

    expect(fn () => $controller->renderCallSafely(['mode' => 'nope']))
        ->toThrow(fn (HttpException $e) => expect($e->getStatusCode())->toBe(404));

    auth()->logout();

    expect(fn () => $controller->renderCallSafely(['mode' => 'dashboard']))
        ->toThrow(fn (HttpException $e) => expect($e->getStatusCode())->toBe(403));
});

it('keeps filters on render-blade pagination links', function () {
    WarehouseStock::factory()->count(31)->create([
        'warehouse_id' => $this->warehouse->id,
        'inventory_product_id' => $this->product->id,
    ]);
    $this->withSession([RenderBladeController::key() => ['seed-token']]);

    $html = $this->postJson(route('renderBlade'), [
        'name' => WarehouseController::class,
        'method' => 'components',
        'target' => '#warehouse-inventory-results',
        'params' => ['mode' => 'inventory-results', 'warehouse' => (string) $this->warehouse->id, 'page' => '2'],
        'url' => route('warehouse.inventory'),
        'key' => 'seed-token',
    ])->assertOk()->json('html');

    expect($html)
        ->toContain('2 / 2')
        ->toContain('data-param-warehouse="'.$this->warehouse->id.'"')
        ->toContain('warehouse='.$this->warehouse->id);
});

describe('WarehouseLinker', function () {
    beforeEach(function () {
        request()->headers->set('referer', route('warehouse.inventory'));
        $this->linker = new WarehouseLinker;
    });

    it('re-renders only the results on filter, back on page one', function () {
        $response = $this->linker->dispatch('filterInventory', [
            'warehouse' => $this->warehouse->id, 'q' => ' router ', 'page' => 3,
        ], $this->user->id);

        $step = $response->toArray()['pipeline'][0];

        expect($response->ok)->toBeTrue()
            ->and($step['fn'])->toBe('render.fragment')
            ->and($step['args']['target'])->toBe('#warehouse-inventory-results')
            ->and($step['args']['params'])->toBe([
                'mode' => 'inventory-results', 'warehouse' => $this->warehouse->id, 'q' => 'router', 'page' => 1,
            ]);
    });

    it('validates filter ids against the database', function () {
        $response = $this->linker->dispatch('filterInventory', ['warehouse' => 999999], $this->user->id);

        expect($response->kind)->toBe(LinkerResponse::KIND_VALIDATION)
            ->and($response->errors)->toHaveKey('warehouse');
    });

    it('receives stock and refreshes the results', function () {
        $response = $this->linker->dispatch('receive', [
            'warehouse_id' => $this->warehouse->id,
            'inventory_product_id' => $this->product->id,
            'batch_number' => 'LOT-B',
            'quantity' => 7,
            'expires_at' => '',
            'note' => '採購單 PO-1',
            'warehouse' => '',
            'q' => '',
        ], $this->user->id);

        $fns = collect($response->toArray()['pipeline'])->pluck('fn')->all();

        expect($response->ok)->toBeTrue()
            ->and($fns)->toBe(['ui.toast', 'form.reset', 'render.fragment'])
            ->and(WarehouseStock::query()->where('batch_number', 'LOT-B')->value('quantity'))->toBe(7)
            ->and(WarehouseStock::query()->where('batch_number', 'LOT-B')->value('expires_at'))->toBeNull()
            ->and(StockMovement::query()->where('type', 'receipt')->count())->toBe(1);
    });

    it('turns inventory service rule violations into field errors', function () {
        $response = $this->linker->dispatch('adjust', [
            'stock' => $this->stock->id,
            'new_quantity' => 2,
            'note' => '盤點',
        ], $this->user->id);

        expect($response->kind)->toBe(LinkerResponse::KIND_VALIDATION)
            ->and($response->errors)->toHaveKey('new_quantity')
            ->and($this->stock->fresh()->quantity)->toBe(20);
    });

    it('adjusts stock and stays on the current page', function () {
        $response = $this->linker->dispatch('adjust', [
            'stock' => $this->stock->id,
            'new_quantity' => 12,
            'note' => '月底盤點',
            'page' => 2,
        ], $this->user->id);

        $render = collect($response->toArray()['pipeline'])->firstWhere('fn', 'render.fragment');

        expect($response->ok)->toBeTrue()
            ->and($this->stock->fresh()->quantity)->toBe(12)
            ->and($render['args']['params']['page'])->toBe(2)
            ->and($render['args']['fresh'])->toBeTrue();
    });

    it('filters movements into the movements results host', function () {
        request()->headers->set('referer', route('warehouse.movements'));

        $response = $this->linker->dispatch('filterMovements', ['type' => 'receipt', 'product' => ''], $this->user->id);
        $step = $response->toArray()['pipeline'][0];

        expect($step['args']['target'])->toBe('#warehouse-movements-results')
            ->and($step['args']['params'])->toBe(['mode' => 'movements-results', 'type' => 'receipt', 'page' => 1]);
    });

    it('refuses calls from other pages', function () {
        request()->headers->set('referer', route('warehouse.index'));

        expect($this->linker->dispatch('filterInventory', [], $this->user->id)->kind)
            ->toBe(LinkerResponse::KIND_POLICY);
    });
});
