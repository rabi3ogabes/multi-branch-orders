<?php

namespace App\Domain\Dispatch;

use App\Domain\Dispatch\Events\DriverLocationUpdated;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverLocation;
use Carbon\CarbonImmutable;

/**
 * Batched location points from the driver app (or the simulator).
 *
 * The newest point (by recorded_at) becomes the driver's live position:
 * drivers.last_*, last_seen_at = now and the locator. Points are sampled
 * into driver_locations, at most one per driver per 30 s.
 * DriverLocationUpdated then tells the customers' tracking pages.
 */
final class LocationIngest
{
    public function __construct(private readonly DriverLocator $locator) {}

    /**
     * @param  list<array{lat: float, lng: float, accuracy?: float|null, speed?: float|null, heading?: int|null, battery?: int|null, recorded_at: CarbonImmutable}>  $points
     * @return int points accepted
     *
     * @throws DispatchError 409 when the driver is offline
     */
    public function ingest(Driver $driver, array $points, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        if ($driver->status === DriverStatus::Offline) {
            throw DispatchError::status(__('driver.errors.offline'));
        }
        if ($points === []) {
            return 0;
        }

        usort($points, fn (array $a, array $b) => $a['recorded_at']->getTimestamp() <=> $b['recorded_at']->getTimestamp());
        $latest = $points[array_key_last($points)];
        $tripId = $driver->activeTrip()?->id;

        $sample = (int) config('platform.dispatch.location_sample_seconds', 30);
        $lastStored = DriverLocation::query()->where('driver_id', $driver->id)->max('recorded_at');
        $last = $lastStored === null ? null : CarbonImmutable::parse((string) $lastStored);

        $rows = [];
        foreach ($points as $point) {
            if ($last !== null && $point['recorded_at']->lessThan($last->addSeconds($sample))) {
                continue;
            }
            $rows[] = [
                'driver_id' => $driver->id,
                'lat' => $point['lat'],
                'lng' => $point['lng'],
                'accuracy_m' => $point['accuracy'] ?? null,
                'speed_kmh' => $point['speed'] ?? null,
                'heading' => $point['heading'] ?? null,
                'battery' => $point['battery'] ?? null,
                'trip_id' => $tripId,
                'recorded_at' => $point['recorded_at']->utc(),
                'created_at' => $now,
            ];
            $last = $point['recorded_at'];
        }
        if ($rows !== []) {
            DriverLocation::query()->insert($rows);
        }

        $driver->forceFill([
            'last_lat' => $latest['lat'],
            'last_lng' => $latest['lng'],
            'last_heading' => $latest['heading'] ?? $driver->last_heading,
            'last_speed_kmh' => $latest['speed'] ?? null,
            'last_battery' => $latest['battery'] ?? $driver->last_battery,
            'last_seen_at' => $now,
        ])->save();
        $this->locator->update($driver, $latest['lat'], $latest['lng']);
        DriverLocationUpdated::dispatch($driver, (float) $latest['lat'], (float) $latest['lng'], $now, $tripId);

        return count($points);
    }
}
