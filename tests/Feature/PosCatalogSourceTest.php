<?php

use App\Models\InventoryProduct;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Support\DomTransport\Pos\PosCatalogSource;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(LazilyRefreshDatabase::class);

it('returns database inventory first and fills remaining catalog deterministically', function () {
    config()->set('dom_transport.demo.catalog_items', 4);
    $warehouse = Warehouse::factory()->create(['code' => 'LIVE-01', 'active' => true]);
    $product = InventoryProduct::factory()->create([
        'sku' => 'LIVE-COFFEE',
        'name' => '現場咖啡豆',
        'category' => '咖啡吧',
    ]);
    WarehouseStock::factory()->for($warehouse)->for($product, 'product')->create([
        'quantity' => 12,
        'reserved_quantity' => 2,
    ]);
    $source = app(PosCatalogSource::class);

    $products = $source->products('warehouse-'.$warehouse->id);

    expect($products)->toHaveCount(4)
        ->and($products[0])->toMatchArray([
            'sku' => 'LIVE-COFFEE',
            'available' => 10,
            'origin' => 'database',
        ])
        ->and($products[1]['origin'])->toBe('demo');
});

it('returns stable fallback products without writing database records', function () {
    config()->set('dom_transport.demo.catalog_items', 12);
    $source = app(PosCatalogSource::class);

    $first = $source->products('demo-tpe');
    $second = $source->products('demo-tpe');

    expect($first)->toHaveCount(12)
        ->and($second)->toBe($first);
    $this->assertDatabaseCount('inventory_products', 0);
    $this->assertDatabaseCount('warehouse_stocks', 0);
});

it('filters database and fallback products with one query', function () {
    config()->set('dom_transport.demo.catalog_items', 20);
    $source = app(PosCatalogSource::class);

    $products = $source->products('demo-tpe', '鍵盤');

    expect($products)->not->toBeEmpty()
        ->and(collect($products)->pluck('name')->every(fn (string $name): bool => str_contains($name, '鍵盤')))->toBeTrue();
});

it('rejects unknown warehouse identifiers', function () {
    $source = app(PosCatalogSource::class);

    expect(fn () => $source->products('other-user-warehouse'))
        ->toThrow(ValidationException::class, 'Unknown POS warehouse.');
});
