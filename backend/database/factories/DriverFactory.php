<?php

namespace Database\Factories;

use App\Domain\Branches\Models\Company;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Enums\Vehicle;
use App\Domain\Drivers\Models\Driver;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Driver>
 */
class DriverFactory extends Factory
{
    protected $model = Driver::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory()->driver(),
            'company_id' => Company::factory(),
            'vehicle' => Vehicle::Motorbike,
            'status' => DriverStatus::Offline,
            'rating' => 5.0,
            'cash_in_hand' => 0,
            'active' => true,
        ];
    }

    /** Online and seen just now at the given point. */
    public function availableAt(float $lat, float $lng, ?int $heading = null): static
    {
        return $this->state(fn () => [
            'status' => DriverStatus::Available,
            'last_lat' => $lat,
            'last_lng' => $lng,
            'last_heading' => $heading,
            'last_seen_at' => CarbonImmutable::now(),
        ]);
    }
}
