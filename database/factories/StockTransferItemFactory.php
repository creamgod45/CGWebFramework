<?php

namespace Database\Factories;

use App\Models\InventoryProduct;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\WarehouseStock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockTransferItem>
 */
class StockTransferItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'stock_transfer_id' => StockTransfer::factory(),
            'warehouse_stock_id' => WarehouseStock::factory(),
            'inventory_product_id' => InventoryProduct::factory(),
            'sku' => fake()->bothify('SKU-####'),
            'product_name' => fake()->words(3, true),
            'batch_number' => fake()->bothify('LOT-######'),
            'unit' => fake()->randomElement(['箱', '件', '盒']),
            'quantity' => fake()->numberBetween(1, 20),
            'unit_weight_grams' => fake()->numberBetween(100, 10000),
        ];
    }
}
