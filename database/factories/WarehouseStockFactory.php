<?php

namespace Database\Factories;

use App\Models\InventoryProduct;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WarehouseStock>
 */
class WarehouseStockFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'warehouse_id' => Warehouse::factory(),
            'inventory_product_id' => InventoryProduct::factory(),
            'batch_number' => fake()->unique()->bothify('LOT-######'),
            'quantity' => fake()->numberBetween(20, 500),
            'reserved_quantity' => 0,
            'expires_at' => fake()->optional()->dateTimeBetween('+2 months', '+2 years'),
        ];
    }
}
