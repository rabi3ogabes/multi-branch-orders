<?php

namespace App\Domain\Dispatch;

use App\Domain\Drivers\Models\Driver;
use Carbon\CarbonImmutable;

/**
 * score = a·eta_min + b·active_orders + c/(minutes_since_last_order + 1)
 *       + d·(1 − rating/5) − e·same_direction
 *
 * Lowest wins. Weights come from config('platform.dispatch.weights').
 * same_direction is 1 when the driver's heading is within 45° of the bearing
 * from the branch to the first stop. A driver who has never delivered counts
 * as idle for a day (the fairness term is then near zero).
 */
final class CandidateScorer
{
    public const SAME_DIRECTION_DEGREES = 45.0;

    private const NEVER_DELIVERED_MINUTES = 1440;

    /**
     * @param  float  $distanceKm  straight-line km from the driver to the branch
     * @param  float|null  $tripBearing  bearing branch → first stop
     */
    public function score(Driver $driver, float $distanceKm, int $activeOrders, ?float $tripBearing, CarbonImmutable $now): Candidate
    {
        $w = $this->weights();
        $eta = Geo::etaSeconds($distanceKm);
        $idleMinutes = $driver->last_order_at === null
            ? self::NEVER_DELIVERED_MINUTES
            : max(0.0, $driver->last_order_at->diffInSeconds($now, false) / 60);
        $sameDirection = $tripBearing !== null
            && $driver->last_heading !== null
            && Geo::angleBetween((float) $driver->last_heading, $tripBearing) <= self::SAME_DIRECTION_DEGREES;

        $score = $w['a'] * ($eta / 60)
            + $w['b'] * $activeOrders
            + $w['c'] / ($idleMinutes + 1)
            + $w['d'] * (1 - min(5.0, max(0.0, $driver->rating)) / 5)
            - $w['e'] * ($sameDirection ? 1 : 0);

        return new Candidate($driver, $distanceKm, $eta, $activeOrders, $sameDirection, round($score, 3));
    }

    /**
     * @return array{a: float, b: float, c: float, d: float, e: float}
     */
    public function weights(): array
    {
        $config = (array) config('platform.dispatch.weights', []);
        $defaults = ['a' => 1.0, 'b' => 4.0, 'c' => 3.0, 'd' => 5.0, 'e' => 3.0];

        $weights = [];
        foreach ($defaults as $key => $default) {
            $value = $config[$key] ?? $default;
            $weights[$key] = is_numeric($value) ? (float) $value : $default;
        }

        return $weights;
    }
}
