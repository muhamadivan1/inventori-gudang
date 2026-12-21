<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'sku' => 'BRG-'.fake()->unique()->numerify('####'),
            'name' => ucfirst(fake()->words(3, true)),
            'category_id' => fn () => Category::query()->firstOrCreate(['name' => 'Umum'])->id,
            'unit' => 'pcs',
            'min_stock' => 10,
            'reorder_qty' => 50,
            'is_active' => true,
        ];
    }
}
