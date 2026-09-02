<?php

namespace Database\Factories;

use App\Models\InventoryProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InventoryProduct>
 */
class InventoryProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sku' => fake()->unique()->bothify('SKU-####'),
            'name' => fake()->words(3, true),
            'category' => fake()->randomElement(['常溫', '冷藏', '耗材']),
            'unit' => fake()->randomElement(['箱', '件', '盒']),
            'unit_weight_grams' => fake()->numberBetween(100, 10000),
            'active' => true,
        ];
    }
}
