<?php

namespace Database\Factories;

use App\Domain\Branches\Models\Brand;
use App\Domain\Menu\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    public function definition(): array
    {
        return [
            'brand_id' => Brand::factory(),
            'name_en' => ucfirst(fake()->word()),
            'name_ar' => 'قسم '.fake()->word(),
            'sort' => fake()->numberBetween(0, 20),
            'is_active' => true,
        ];
    }
}
