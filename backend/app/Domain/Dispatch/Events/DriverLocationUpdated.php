<?php

namespace App\Domain\Dispatch\Events;

use App\Domain\Drivers\Models\Driver;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A driver's live position changed (LocationIngest). Not broadcast itself;
 * listeners decide who should see it (the customers' tracking pages).
 */
class DriverLocationUpdated
{
    use Dispatchable;

    public function __construct(
        public Driver $driver,
        public float $lat,
        public float $lng,
        public CarbonImmutable $at,
        public ?int $tripId,
    ) {}
}
