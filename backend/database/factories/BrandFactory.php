<?php

namespace Database\Factories;

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Brand>
 */
class BrandFactory extends Factory
{
    protected $model = Brand::class;

    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->word()).' Kitchen';

        return [
            'company_id' => Company::factory(),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'name_en' => $name,
            'name_ar' => 'مطبخ '.fake()->word(),
            'colors' => ['primary' => '#D98A1F', 'secondary' => '#1B1B1B'],
            'is_active' => true,
        ];
    }
}
