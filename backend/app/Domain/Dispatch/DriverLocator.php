<?php

namespace App\Domain\Dispatch;

use App\Domain\Drivers\Models\Driver;
use Carbon\CarbonImmutable;

/**
 * Finds live drivers near a point. Only `available` and `on_trip` drivers
 * seen within platform.dispatch.seen_within_seconds count.
 * Bound to RedisDriverLocator or DatabaseDriverLocator by
 * config('platform.dispatch.locator').
 */
interface DriverLocator
{
    public function update(Driver $driver, float $lat, float $lng): void;

    public function remove(Driver $driver): void;

    /**
     * Nearest first.
     *
     * @return list<array{driver_id: int, distance_km: float}>
     */
    public function nearby(int $companyId, float $lat, float $lng, float $radiusKm, ?CarbonImmutable $now = null): array;
}
