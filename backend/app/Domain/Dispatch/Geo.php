<?php

namespace App\Domain\Dispatch;

/**
 * Distances, bearings and ETAs without a routing API.
 *
 * Road distance ≈ great-circle distance × road_factor; ETA = road km at
 * speed_kmh (both from config('platform.dispatch')).
 */
final class Geo
{
    private const EARTH_RADIUS_KM = 6371.0088;

    /** Great-circle distance in km. */
    public static function distanceKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($a)));
    }

    /** Initial bearing from point 1 to point 2, degrees 0–360 (0 = north). */
    public static function bearing(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $φ1 = deg2rad($lat1);
        $φ2 = deg2rad($lat2);
        $Δλ = deg2rad($lng2 - $lng1);
        $y = sin($Δλ) * cos($φ2);
        $x = cos($φ1) * sin($φ2) - sin($φ1) * cos($φ2) * cos($Δλ);

        return fmod(rad2deg(atan2($y, $x)) + 360.0, 360.0);
    }

    /** Smallest angle between two bearings, 0–180. */
    public static function angleBetween(float $a, float $b): float
    {
        $diff = fmod(abs($a - $b), 360.0);

        return $diff > 180.0 ? 360.0 - $diff : $diff;
    }

    public static function roadFactor(): float
    {
        return (float) config('platform.dispatch.road_factor', 1.3);
    }

    public static function speedKmh(): float
    {
        return max(1.0, (float) config('platform.dispatch.speed_kmh', 25));
    }

    /** Estimated road km for a straight-line distance. */
    public static function roadKm(float $straightKm): float
    {
        return $straightKm * self::roadFactor();
    }

    /** Seconds to cover a straight-line distance by road. */
    public static function etaSeconds(float $straightKm): int
    {
        return (int) round(self::roadKm($straightKm) / self::speedKmh() * 3600);
    }

    /**
     * The point $km along the straight line from 1 to 2 (stops at 2).
     *
     * @return array{0: float, 1: float} [lat, lng]
     */
    public static function moveTowards(float $lat1, float $lng1, float $lat2, float $lng2, float $km): array
    {
        $total = self::distanceKm($lat1, $lng1, $lat2, $lng2);
        if ($total <= 0.0 || $km >= $total) {
            return [$lat2, $lng2];
        }
        $f = $km / $total;

        return [$lat1 + ($lat2 - $lat1) * $f, $lng1 + ($lng2 - $lng1) * $f];
    }
}
