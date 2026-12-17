<?php

namespace App\Domain\Dispatch;

use App\Domain\Drivers\Models\Driver;

/** A scored driver for one trip. Lower score wins. */
final readonly class Candidate
{
    public function __construct(
        public Driver $driver,
        public float $distanceKm,
        public int $etaSeconds,
        public int $activeOrders,
        public bool $sameDirection,
        public float $score,
    ) {}
}
