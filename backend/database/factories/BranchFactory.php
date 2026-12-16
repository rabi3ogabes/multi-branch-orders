<?php

namespace Database\Factories;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Support\GeoJsonPolygon;
use App\Domain\Branches\Support\OpeningHours;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    public function definition(): array
    {
        // Somewhere in central Riyadh.
        $lat = fake()->randomFloat(5, 24.65, 24.80);
        $lng = fake()->randomFloat(5, 46.62, 46.78);
        $name = fake()->unique()->streetName();

        return [
            'brand_id' => Brand::factory(),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(5)),
            'name_en' => $name,
            'name_ar' => 'فرع '.fake()->word(),
            'lat' => $lat,
            'lng' => $lng,
            'delivery_zone' => GeoJsonPolygon::circle($lat, $lng, 5),
            'timezone' => 'Asia/Riyadh',
            'opening_hours' => array_fill_keys(OpeningHours::DAYS, [['00:00', '24:00']]),
            'status' => BranchStatus::Open,
            'is_active' => true,
        ];
    }

    public function at(float $lat, float $lng, float $radiusKm = 5): static
    {
        return $this->state(fn () => [
            'lat' => $lat,
            'lng' => $lng,
            'delivery_zone' => GeoJsonPolygon::circle($lat, $lng, $radiusKm),
        ]);
    }
}
