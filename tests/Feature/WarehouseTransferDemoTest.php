<?php

use App\Http\Controllers\TestWarehouseTransferController;
use App\Http\LinkerComponents\WarehouseTransferLinker;
use App\Models\InventoryProduct;
use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Support\Linker\LinkerMode;
use App\Support\Linker\LinkerResponse;
use App\Support\Linker\StatelessLinkerToken;
use Database\Seeders\WarehouseTransferDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    $this->travelTo('2026-09-03 09:00:00');
    request()->headers->set('referer', route('test.stateless-transfer'));

    $this->source = Warehouse::factory()->create(['code' => 'TPE-01', 'name' => '台北中央倉']);
    $this->destination = Warehouse::factory()->create(['code' => 'KHH-01', 'name' => '高雄南區倉']);
    $this->product = InventoryProduct::factory()->create([
        'sku' => 'CG-ROUTER-X1',
        'name' => '企業級邊緣路由器 X1',
        'unit' => '台',
        'unit_weight_grams' => 1500,
    ]);
    $this->stock = WarehouseStock::factory()->create([
        'warehouse_id' => $this->source->id,
        'inventory_product_id' => $this->product->id,
        'batch_number' => 'TPE-RX1-2608',
        'quantity' => 20,
        'reserved_quantity' => 2,
    ]);
});

function transferArgs(array $overrides = []): array
{
    return array_replace([
        'request_id' => (string) Str::uuid(),
        'source_warehouse_id' => test()->source->id,
        'destination_warehouse_id' => test()->destination->id,
        'warehouse_stock_id' => test()->stock->id,
        'quantity' => 3,
        'shipping_method' => 'standard',
        'reason' => '南區專案緊急補貨',
        'notes' => '上午到貨',
    ], $overrides);
}

it('renders a stateless transfer form without an instance UUID', function () {
    $response = $this->get(route('test.stateless-transfer'));

    $response
        ->assertOk()
        ->assertSee('跨倉調貨申請中心')
        ->assertSee('data-linker-mode="stateless"', false)
        ->assertDontSee('data-linker-instance=', false)
        ->assertSee('TPE-01', false);
});

it('links to the stateless transfer demo from the test page', function () {
    $this->get(route('test.index'))
        ->assertOk()
        ->assertSee(route('test.stateless-transfer'), false);
});

it('seeds complete warehouse inventory demo data', function () {
    WarehouseStock::query()->delete();
    InventoryProduct::query()->delete();
    Warehouse::query()->delete();

    $this->seed(WarehouseTransferDemoSeeder::class);

    expect(Warehouse::query()->count())->toBe(3)
        ->and(InventoryProduct::query()->count())->toBe(5)
        ->and(WarehouseStock::query()->count())->toBe(9);
});

it('searches available product stock from the selected warehouse', function () {
    $view = (new TestWarehouseTransferController)->renderCallSafely([
        'mode' => 'products',
        'source_warehouse_id' => $this->source->id,
        'query' => 'ROUTER',
    ]);

    expect($view->render())
        ->toContain('CG-ROUTER-X1')
        ->toContain('可用 18 台');
});

it('clears dependent resources when the source warehouse changes', function () {
    $response = (new WarehouseTransferLinker)->dispatch('changeSource', [
        'source_warehouse_id' => $this->source->id,
    ], $this->user->id);
    $targets = collect($response->toArray()['pipeline'])->pluck('args.target')->all();

    expect($response->ok)->toBeTrue()
        ->and($response->data)->toMatchArray([
            'warehouseStockId' => null,
            'selectedSku' => '',
            'availableQuantity' => 0,
        ])
        ->and($targets)->toBe([
            '#warehouse-transfer-destination',
            '#warehouse-transfer-products',
            '#warehouse-transfer-selected-stock',
        ]);
});

it('calculates a quote from current database stock without an instance', function () {
    $response = (new WarehouseTransferLinker)->dispatch('quote', transferArgs(), $this->user->id);

    expect(WarehouseTransferLinker::mode())->toBe(LinkerMode::Stateless)
        ->and($response->ok)->toBeTrue()
        ->and($response->data)->toMatchArray([
            'quoteReady' => true,
            'quoteQuantity' => '3 台',
            'quoteWeight' => '4.50 kg',
            'quoteArrival' => '2026-09-06',
            'totalWeightGrams' => 4500,
            'estimatedShippingCost' => 134.0,
        ]);
});

it('rejects a quantity greater than current available stock', function () {
    $response = (new WarehouseTransferLinker)->dispatch(
        'submit',
        transferArgs(['quantity' => 19]),
        $this->user->id,
    );

    expect($response->ok)->toBeFalse()
        ->and($response->kind)->toBe(LinkerResponse::KIND_VALIDATION)
        ->and($response->errors)->toHaveKey('quantity')
        ->and($this->stock->fresh()->reserved_quantity)->toBe(2);

    $this->assertDatabaseCount('stock_transfers', 0);
});

it('creates a pending transfer and reserves stock atomically', function () {
    $args = transferArgs();
    $url = StatelessLinkerToken::issue(WarehouseTransferLinker::$alias, $this->user->id);

    $response = $this
        ->withHeader('Referer', route('test.stateless-transfer'))
        ->postJson($url, ['method' => 'submit', 'args' => $args]);

    $response
        ->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonStructure(['data' => ['transferNumber'], 'url']);

    expect($this->stock->fresh()->reserved_quantity)->toBe(5);

    $this->assertDatabaseHas('stock_transfers', [
        'request_id' => $args['request_id'],
        'requested_by' => $this->user->id,
        'status' => 'pending',
        'total_quantity' => 3,
    ]);
    $this->assertDatabaseHas('stock_transfer_items', [
        'warehouse_stock_id' => $this->stock->id,
        'sku' => 'CG-ROUTER-X1',
        'quantity' => 3,
    ]);
});

it('returns the existing transfer when the same request id is submitted again', function () {
    $args = transferArgs(['request_id' => '11111111-1111-4111-8111-111111111111']);
    $linker = new WarehouseTransferLinker;

    $first = $linker->dispatch('submit', $args, $this->user->id);
    $second = $linker->dispatch('submit', $args, $this->user->id);

    expect($first->ok)->toBeTrue()
        ->and($second->ok)->toBeTrue()
        ->and($second->data['transferId'])->toBe($first->data['transferId'])
        ->and($this->stock->fresh()->reserved_quantity)->toBe(5)
        ->and(StockTransfer::query()->where('request_id', $args['request_id'])->count())->toBe(1);
});

it('scopes request idempotency to each authenticated user', function () {
    $requestId = '22222222-2222-4222-8222-222222222222';
    $linker = new WarehouseTransferLinker;
    $first = $linker->dispatch('submit', transferArgs(['request_id' => $requestId]), $this->user->id);
    $otherUser = User::factory()->create();
    $this->actingAs($otherUser);

    $second = $linker->dispatch('submit', transferArgs(['request_id' => $requestId]), $otherUser->id);

    expect($first->ok)->toBeTrue()
        ->and($second->ok)->toBeTrue()
        ->and($second->data['transferId'])->not->toBe($first->data['transferId'])
        ->and($this->stock->fresh()->reserved_quantity)->toBe(8)
        ->and(StockTransfer::query()->where('request_id', $requestId)->count())->toBe(2);
});
