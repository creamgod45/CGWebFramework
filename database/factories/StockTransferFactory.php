<?php

namespace Database\Factories;

use App\Models\StockTransfer;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StockTransfer>
 */
class StockTransferFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'request_id' => (string) Str::uuid(),
            'number' => fake()->unique()->bothify('TR-########'),
            'requested_by' => User::factory(),
            'source_warehouse_id' => Warehouse::factory(),
            'destination_warehouse_id' => Warehouse::factory(),
            'status' => 'pending',
            'shipping_method' => 'standard',
            'reason' => fake()->sentence(6),
            'notes' => fake()->optional()->sentence(),
            'total_quantity' => fake()->numberBetween(1, 20),
            'total_weight_grams' => fake()->numberBetween(100, 200000),
            'estimated_shipping_cost' => fake()->randomFloat(2, 80, 5000),
            'expected_arrival_date' => now()->addDays(3),
        ];
    }
}
