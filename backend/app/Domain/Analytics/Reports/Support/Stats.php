<?php

namespace App\Domain\Analytics\Reports\Support;

use Carbon\CarbonInterface;

/** Small, exact statistics shared by the reports. */
final class Stats
{
    /**
     * Mean, rounded; null for no values.
     *
     * @param  array<int|float>  $values
     */
    public static function avg(array $values, int $precision = 1): ?float
    {
        return $values === [] ? null : round(array_sum($values) / count($values), $precision);
    }

    /**
     * 90th percentile, nearest-rank method (the smallest value with at least
     * 90% of the values at or below it); null for no values.
     *
     * @param  array<int|float>  $values
     */
    public static function p90(array $values, int $precision = 1): ?float
    {
        if ($values === []) {
            return null;
        }

        $sorted = array_values($values);
        sort($sorted);
        $rank = (int) ceil(0.9 * count($sorted));

        return round((float) $sorted[max(0, $rank - 1)], $precision);
    }

    /** Part of whole in percent (one decimal); null when the whole is zero. */
    public static function pct(int|float $part, int|float $whole, int $precision = 1): ?float
    {
        return $whole > 0 ? round($part * 100 / $whole, $precision) : null;
    }

    /** Minutes from one moment to another; null when either is missing or the order is reversed. */
    public static function minutes(?CarbonInterface $from, ?CarbonInterface $to): ?float
    {
        if ($from === null || $to === null || $to->lessThan($from)) {
            return null;
        }

        return $from->diffInSeconds($to) / 60;
    }

    /** Integer average of minor units (rounded), 0 when there is nothing to divide. */
    public static function perUnit(int $amount, int $count): int
    {
        return $count > 0 ? (int) round($amount / $count) : 0;
    }
}
