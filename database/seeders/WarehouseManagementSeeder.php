<?php

namespace Database\Seeders;

use App\Models\BillOfMaterial;
use App\Models\InventoryProduct;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class WarehouseManagementSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $warehouse = Warehouse::query()->updateOrCreate(
            ['code' => 'TPE-01'],
            ['name' => '台北中央倉', 'city' => '台北', 'active' => true],
        );

        $products = collect([
            ['sku' => 'MAT-PCB-IOT', 'name' => 'IoT 控制板', 'category' => '電子料', 'type' => 'material', 'unit' => '片', 'unit_weight_grams' => 85, 'minimum_stock' => 100],
            ['sku' => 'MAT-CASE-AL', 'name' => '鋁合金外殼', 'category' => '機構料', 'type' => 'material', 'unit' => '組', 'unit_weight_grams' => 420, 'minimum_stock' => 80],
            ['sku' => 'MAT-POWER-24', 'name' => '24V 電源模組', 'category' => '電子料', 'type' => 'material', 'unit' => '組', 'unit_weight_grams' => 180, 'minimum_stock' => 80],
            ['sku' => 'CON-PACK-IOT', 'name' => 'IoT 成品包材', 'category' => '包裝耗材', 'type' => 'consumable', 'unit' => '套', 'unit_weight_grams' => 95, 'minimum_stock' => 150],
            ['sku' => 'FG-IOT-HUB', 'name' => '工業 IoT 邊緣閘道器', 'category' => 'IoT 成品', 'type' => 'finished_good', 'unit' => '台', 'unit_weight_grams' => 980, 'minimum_stock' => 30],
        ])->mapWithKeys(function (array $attributes): array {
            $product = InventoryProduct::query()->updateOrCreate(
                ['sku' => $attributes['sku']],
                $attributes + ['active' => true],
            );

            return [$attributes['sku'] => $product];
        });

        foreach (['CG-ROUTER-X1', 'CG-SWITCH-24', 'CG-SENSOR-T', 'CG-UPS-1500'] as $sku) {
            InventoryProduct::query()->where('sku', $sku)->update(['type' => 'finished_good', 'minimum_stock' => 10]);
        }
        InventoryProduct::query()->where('sku', 'CG-CABLE-C6')->update(['type' => 'consumable', 'minimum_stock' => 20]);

        foreach ([
            ['MAT-PCB-IOT', 'OPEN-PCB-2609', 500],
            ['MAT-CASE-AL', 'OPEN-CASE-2609', 320],
            ['MAT-POWER-24', 'OPEN-PWR-2609', 350],
            ['CON-PACK-IOT', 'OPEN-PACK-2609', 600],
        ] as [$sku, $batch, $quantity]) {
            $stock = WarehouseStock::query()->updateOrCreate(
                ['warehouse_id' => $warehouse->id, 'inventory_product_id' => $products[$sku]->id, 'batch_number' => $batch],
                ['quantity' => $quantity, 'reserved_quantity' => 0, 'expires_at' => null],
            );

            StockMovement::query()->firstOrCreate(
                ['number' => 'OPEN-'.$batch],
                [
                    'warehouse_id' => $warehouse->id,
                    'inventory_product_id' => $products[$sku]->id,
                    'warehouse_stock_id' => $stock->id,
                    'type' => 'receipt',
                    'batch_number' => $batch,
                    'quantity_delta' => $quantity,
                    'balance_after' => $quantity,
                    'note' => '系統導入期初庫存',
                    'occurred_at' => now(),
                ],
            );
        }

        foreach ([
            ['MAT-PCB-IOT', 1, 2],
            ['MAT-CASE-AL', 1, 1],
            ['MAT-POWER-24', 1, 2],
            ['CON-PACK-IOT', 1, 0],
        ] as [$materialSku, $quantity, $scrapRate]) {
            BillOfMaterial::query()->updateOrCreate(
                ['product_id' => $products['FG-IOT-HUB']->id, 'material_id' => $products[$materialSku]->id],
                ['quantity' => $quantity, 'scrap_rate' => $scrapRate],
            );
        }
    }
}
