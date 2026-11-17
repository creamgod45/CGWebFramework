<?php

use App\Models\BillOfMaterial;
use App\Models\InventoryProduct;
use App\Models\MaterialRequest;
use App\Models\ProductionOrder;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\Warehouse\InventoryService;
use App\Services\Warehouse\MaterialRequestService;
use App\Services\Warehouse\ProductionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->warehouse = Warehouse::factory()->create();
});

it('requires authentication and renders the warehouse dashboard', function () {
    $this->get(route('warehouse.index'))->assertRedirect(route('login'));

    $this->actingAs($this->user)
        ->get(route('warehouse.index'))
        ->assertOk()
        ->assertSee('倉儲與生產營運總覽');
});

it('renders every warehouse management workspace', function () {
    $this->actingAs($this->user);

    foreach ([
        'warehouse.inventory',
        'warehouse.movements',
        'warehouse.catalog',
        'warehouse.material-requests.index',
        'warehouse.material-requests.create',
        'warehouse.production-orders.index',
        'warehouse.production-orders.create',
    ] as $routeName) {
        $this->get(route($routeName))->assertOk();
    }
});

it('accepts browser forms with unused material rows', function () {
    $material = InventoryProduct::factory()->create(['type' => 'material']);
    $finishedGood = InventoryProduct::factory()->create(['type' => 'finished_good']);
    $this->actingAs($this->user);

    $this->post(route('warehouse.material-requests.store'), [
        'warehouse_id' => $this->warehouse->id,
        'department' => '製造部',
        'purpose' => '新產品試產',
        'needed_at' => now()->addDay()->toDateString(),
        'items' => [
            ['inventory_product_id' => $material->id, 'requested_quantity' => 5],
            ['inventory_product_id' => null, 'requested_quantity' => null],
            ['inventory_product_id' => null, 'requested_quantity' => null],
        ],
    ])->assertSessionHasNoErrors();

    $this->post(route('warehouse.catalog.bom.update', $finishedGood), [
        'items' => [
            ['material_id' => $material->id, 'quantity' => 2, 'scrap_rate' => 1],
            ['material_id' => null, 'quantity' => null, 'scrap_rate' => 0],
            ['material_id' => null, 'quantity' => null, 'scrap_rate' => 0],
        ],
    ])->assertSessionHasNoErrors();

    expect(MaterialRequest::query()->count())->toBe(1)
        ->and(MaterialRequest::query()->first()->items()->count())->toBe(1)
        ->and(BillOfMaterial::query()->count())->toBe(1);
});

it('never issues expired inventory', function () {
    $product = InventoryProduct::factory()->create(['type' => 'material']);
    $expired = WarehouseStock::factory()->create([
        'warehouse_id' => $this->warehouse->id,
        'inventory_product_id' => $product->id,
        'quantity' => 50,
        'expires_at' => now()->subDay(),
    ]);
    $valid = WarehouseStock::factory()->create([
        'warehouse_id' => $this->warehouse->id,
        'inventory_product_id' => $product->id,
        'quantity' => 20,
        'expires_at' => now()->addDay(),
    ]);

    app(InventoryService::class)->issue($this->warehouse, $product, 10, $this->user);

    expect($expired->fresh()->quantity)->toBe(50)
        ->and($valid->fresh()->quantity)->toBe(10);
});

it('records receipts and stocktake adjustments in the immutable ledger', function () {
    $product = InventoryProduct::factory()->create(['type' => 'material']);
    $inventory = app(InventoryService::class);

    $stock = $inventory->receive($this->warehouse, $product, 25, 'LOT-001', null, $this->user, '採購到貨');
    $inventory->adjustTo($stock, 23, $this->user, '盤點短少');

    expect($stock->fresh()->quantity)->toBe(23)
        ->and(StockMovement::query()->pluck('quantity_delta')->all())->toBe([25, -2])
        ->and(StockMovement::query()->latest('id')->value('balance_after'))->toBe(23);
});

it('prevents inventory ledger records from being changed or deleted', function () {
    $product = InventoryProduct::factory()->create(['type' => 'material']);
    $movement = app(InventoryService::class)
        ->receive($this->warehouse, $product, 5, 'LOCKED-LOT', null, $this->user)
        ->movements()
        ->latest('id')
        ->first();

    expect(fn () => $movement->update(['note' => 'tampered']))
        ->toThrow(LogicException::class, '不可修改')
        ->and(fn () => $movement->delete())
        ->toThrow(LogicException::class, '不可刪除');
});

it('runs a material request from submission through approval and issue', function () {
    $product = InventoryProduct::factory()->create(['type' => 'material', 'unit' => '個']);
    $stock = WarehouseStock::factory()->create([
        'warehouse_id' => $this->warehouse->id,
        'inventory_product_id' => $product->id,
        'quantity' => 30,
        'reserved_quantity' => 2,
    ]);
    $request = MaterialRequest::query()->create([
        'number' => 'MR-TEST-001',
        'requested_by' => $this->user->id,
        'warehouse_id' => $this->warehouse->id,
        'department' => '製造部',
        'purpose' => '測試領料',
        'status' => 'draft',
        'needed_at' => now()->addDay(),
    ]);
    $item = $request->items()->create([
        'inventory_product_id' => $product->id,
        'requested_quantity' => 10,
    ]);
    $service = app(MaterialRequestService::class);

    $service->submit($request);
    $service->approve($request, $this->user, [$item->id => 8]);
    $service->issue($request, $this->user);

    expect($request->fresh()->status)->toBe('issued')
        ->and($item->fresh()->approved_quantity)->toBe(8)
        ->and($item->fresh()->issued_quantity)->toBe(8)
        ->and($stock->fresh()->quantity)->toBe(22)
        ->and(StockMovement::query()->where('type', 'material_issue')->value('quantity_delta'))->toBe(-8);
});

it('consumes the frozen BOM with FEFO and receives completed products', function () {
    $material = InventoryProduct::factory()->create(['type' => 'material', 'unit' => '個']);
    $finishedGood = InventoryProduct::factory()->create(['type' => 'finished_good', 'unit' => '台']);
    BillOfMaterial::query()->create([
        'product_id' => $finishedGood->id,
        'material_id' => $material->id,
        'quantity' => 2,
        'scrap_rate' => 10,
    ]);
    $earlyBatch = WarehouseStock::factory()->create([
        'warehouse_id' => $this->warehouse->id,
        'inventory_product_id' => $material->id,
        'batch_number' => 'EARLY',
        'quantity' => 7,
        'expires_at' => now()->addMonth(),
    ]);
    $lateBatch = WarehouseStock::factory()->create([
        'warehouse_id' => $this->warehouse->id,
        'inventory_product_id' => $material->id,
        'batch_number' => 'LATE',
        'quantity' => 10,
        'expires_at' => now()->addMonths(2),
    ]);
    $order = ProductionOrder::query()->create([
        'number' => 'MO-TEST-001',
        'product_id' => $finishedGood->id,
        'warehouse_id' => $this->warehouse->id,
        'created_by' => $this->user->id,
        'status' => 'draft',
        'planned_quantity' => 5,
        'completed_quantity' => 0,
        'planned_start_date' => now(),
        'due_date' => now()->addWeek(),
    ]);
    $service = app(ProductionService::class);

    $service->release($order);
    expect($order->materials()->value('required_quantity'))->toBe(11);

    $service->start($order, $this->user);
    expect($earlyBatch->fresh()->quantity)->toBe(0)
        ->and($lateBatch->fresh()->quantity)->toBe(6)
        ->and($order->fresh()->status)->toBe('in_progress');

    $service->complete($order, $this->user, 2, 'FG-LOT-001');
    $service->complete($order, $this->user, 3, 'FG-LOT-001');

    expect($order->fresh()->status)->toBe('completed')
        ->and($order->fresh()->completed_quantity)->toBe(5)
        ->and(WarehouseStock::query()->where('inventory_product_id', $finishedGood->id)->value('quantity'))->toBe(5)
        ->and(StockMovement::query()->where('type', 'production_output')->sum('quantity_delta'))->toBe(5);
});

it('rolls back every material issue when one production component is short', function () {
    $enough = InventoryProduct::factory()->create(['type' => 'material']);
    $short = InventoryProduct::factory()->create(['type' => 'material']);
    $finishedGood = InventoryProduct::factory()->create(['type' => 'finished_good']);

    foreach ([$enough, $short] as $material) {
        BillOfMaterial::query()->create(['product_id' => $finishedGood->id, 'material_id' => $material->id, 'quantity' => 1, 'scrap_rate' => 0]);
    }
    $enoughStock = WarehouseStock::factory()->create(['warehouse_id' => $this->warehouse->id, 'inventory_product_id' => $enough->id, 'quantity' => 10]);
    WarehouseStock::factory()->create(['warehouse_id' => $this->warehouse->id, 'inventory_product_id' => $short->id, 'quantity' => 5]);
    $order = ProductionOrder::query()->create([
        'number' => 'MO-TEST-ROLLBACK', 'product_id' => $finishedGood->id, 'warehouse_id' => $this->warehouse->id,
        'created_by' => $this->user->id, 'status' => 'draft', 'planned_quantity' => 5,
        'completed_quantity' => 0, 'planned_start_date' => now(), 'due_date' => now()->addWeek(),
    ]);
    $service = app(ProductionService::class);
    $service->release($order);
    WarehouseStock::query()->where('inventory_product_id', $short->id)->update(['quantity' => 0]);

    try {
        $service->start($order, $this->user);
        $this->fail('Expected insufficient stock validation failure.');
    } catch (ValidationException) {
        // Expected: the outer transaction must undo the first component issue.
    }

    expect($enoughStock->fresh()->quantity)->toBe(10)
        ->and($order->fresh()->status)->toBe('released')
        ->and(StockMovement::query()->where('type', 'production_consume')->count())->toBe(0);
});
