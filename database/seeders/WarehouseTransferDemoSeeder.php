<?php

namespace Database\Seeders;

use App\Models\InventoryProduct;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class WarehouseTransferDemoSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $warehouses = collect([
            ['code' => 'TPE-01', 'name' => '台北中央倉', 'city' => '台北'],
            ['code' => 'TXG-01', 'name' => '台中轉運倉', 'city' => '台中'],
            ['code' => 'KHH-01', 'name' => '高雄南區倉', 'city' => '高雄'],
        ])->mapWithKeys(function (array $attributes): array {
            $warehouse = Warehouse::query()->updateOrCreate(
                ['code' => $attributes['code']],
                $attributes + ['active' => true],
            );

            return [$attributes['code'] => $warehouse];
        });

        $products = collect([
            ['sku' => 'CG-ROUTER-X1', 'name' => '企業級邊緣路由器 X1', 'category' => '網路設備', 'unit' => '台', 'unit_weight_grams' => 1800],
            ['sku' => 'CG-SWITCH-24', 'name' => '24 埠 PoE 交換器', 'category' => '網路設備', 'unit' => '台', 'unit_weight_grams' => 3200],
            ['sku' => 'CG-SENSOR-T', 'name' => '低溫倉儲感測器', 'category' => 'IoT', 'unit' => '盒', 'unit_weight_grams' => 240],
            ['sku' => 'CG-CABLE-C6', 'name' => 'CAT6 網路線 10m', 'category' => '耗材', 'unit' => '箱', 'unit_weight_grams' => 12500],
            ['sku' => 'CG-UPS-1500', 'name' => 'UPS 不斷電系統 1500VA', 'category' => '電力設備', 'unit' => '台', 'unit_weight_grams' => 11800],
        ])->mapWithKeys(function (array $attributes): array {
            $product = InventoryProduct::query()->updateOrCreate(
                ['sku' => $attributes['sku']],
                $attributes + ['active' => true],
            );

            return [$attributes['sku'] => $product];
        });

        $stockRows = [
            ['TPE-01', 'CG-ROUTER-X1', 'TPE-RX1-2608', 86, 8, null],
            ['TPE-01', 'CG-SWITCH-24', 'TPE-SW24-2607', 42, 4, null],
            ['TPE-01', 'CG-SENSOR-T', 'TPE-ST-2609', 180, 12, '2028-09-30'],
            ['TXG-01', 'CG-ROUTER-X1', 'TXG-RX1-2606', 35, 2, null],
            ['TXG-01', 'CG-CABLE-C6', 'TXG-C6-2608', 72, 5, null],
            ['TXG-01', 'CG-UPS-1500', 'TXG-UPS-2605', 16, 1, null],
            ['KHH-01', 'CG-SWITCH-24', 'KHH-SW24-2608', 28, 3, null],
            ['KHH-01', 'CG-SENSOR-T', 'KHH-ST-2610', 95, 7, '2028-10-31'],
            ['KHH-01', 'CG-CABLE-C6', 'KHH-C6-2607', 54, 6, null],
        ];

        foreach ($stockRows as [$warehouseCode, $sku, $batch, $quantity, $reserved, $expiresAt]) {
            WarehouseStock::query()->updateOrCreate(
                [
                    'warehouse_id' => $warehouses[$warehouseCode]->id,
                    'inventory_product_id' => $products[$sku]->id,
                    'batch_number' => $batch,
                ],
                [
                    'quantity' => $quantity,
                    'reserved_quantity' => $reserved,
                    'expires_at' => $expiresAt,
                ],
            );
        }
    }
}
