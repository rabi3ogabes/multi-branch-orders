<?php

namespace App\Domain\Dispatch;

use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use Carbon\CarbonImmutable;

/**
 * Haversine over drivers.last_lat/lng. Needs no Redis (tests, small fleets).
 * A bounding box narrows the rows first; the exact distance is computed in
 * PHP so the SQL stays portable.
 */
final class DatabaseDriverLocator implements DriverLocator
{
    public function update(Driver $driver, float $lat, float $lng): void
    {
        // drivers.last_lat/lng is the index; LocationIngest has written it.
    }

    public function remove(Driver $driver): void
    {
        // Status and last_seen_at already exclude the driver.
    }

    public function nearby(int $companyId, float $lat, float $lng, float $radiusKm, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $dLat = $radiusKm / 110.574;
        $dLng = $radiusKm / max(0.01, 111.320 * cos(deg2rad($lat)));

        $found = [];
        Driver::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('active', true)
            ->whereIn('status', DriverStatus::locatable())
            ->where('last_seen_at', '>=', $now->subSeconds(LocatorWindow::seconds()))
            ->whereBetween('last_lat', [$lat - $dLat, $lat + $dLat])
            ->whereBetween('last_lng', [$lng - $dLng, $lng + $dLng])
            ->get(['id', 'last_lat', 'last_lng'])
            ->each(function (Driver $driver) use ($lat, $lng, $radiusKm, &$found) {
                $km = Geo::distanceKm($lat, $lng, (float) $driver->last_lat, (float) $driver->last_lng);
                if ($km <= $radiusKm) {
                    $found[] = ['driver_id' => $driver->id, 'distance_km' => round($km, 3)];
                }
            });

        usort($found, fn (array $a, array $b) => $a['distance_km'] <=> $b['distance_km']);

        return $found;
    }
}
