<?php

namespace Database\Factories;

use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'name_en' => ucfirst(fake()->word()).' '.fake()->word(),
            'name_ar' => 'صنف '.fake()->word(),
            'description_en' => fake()->sentence(),
            'base_price' => fake()->numberBetween(9, 89) * 100,
            'prep_minutes' => fake()->numberBetween(5, 20),
            'is_active' => true,
        ];
    }
}
