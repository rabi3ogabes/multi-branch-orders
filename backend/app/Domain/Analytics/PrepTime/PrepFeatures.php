<?php

namespace App\Domain\Analytics\PrepTime;

use Carbon\CarbonInterface;

/**
 * The feature vector of the v2 prep-time model, built the same way from
 * history (training) and from a live order (prediction).
 *
 *   v1           the v1 heuristic's minutes before busy extra and rounding:
 *                slowest + 0.5 × other lines + 0.25 × extra units
 *                + queue_factor × queue (the baseline the model corrects)
 *   units        Σ quantity
 *   lines        number of order lines
 *   slowest      the slowest line's prep minutes
 *   sum_minutes  Σ prep minutes × quantity (total cooking work)
 *   queue        orders in the kitchen (accepted, not yet ready) when the
 *                order was accepted
 *   hour_sin     sin(2π·h/24), h = local hour of day with minutes as a
 *   hour_cos     cos(2π·h/24)  fraction: a cyclic hour, 23:50 ≈ 00:10
 *   weekend      1 on the branch's weekend days (local date), else 0
 *
 * Busy mode is not a feature: branch status is not kept historically, so
 * busy extra minutes are still added on top of the prediction, as in v1.
 */
final class PrepFeatures
{
    public const NAMES = ['v1', 'units', 'lines', 'slowest', 'sum_minutes', 'queue', 'hour_sin', 'hour_cos', 'weekend'];

    /**
     * The v1 heuristic, unrounded and without busy extra. Kept bit-for-bit
     * equal to the arithmetic v1 has always used.
     *
     * @param  list<array{minutes: int, quantity: int}>  $lines
     */
    public static function v1Minutes(array $lines, int $queue, int $queueFactor): float
    {
        if ($lines === []) {
            return 0.0;
        }

        usort($lines, fn (array $a, array $b) => $b['minutes'] <=> $a['minutes']);
        $slowest = $lines[0]['minutes'];

        $extra = 0.0;
        foreach ($lines as $i => $line) {
            if ($i > 0) {
                $extra += 0.5 * $line['minutes'];
            }
            $extra += 0.25 * $line['minutes'] * max(0, $line['quantity'] - 1);
        }

        return $slowest + $extra + $queueFactor * $queue;
    }

    /**
     * @param  list<array{minutes: int, quantity: int}>  $lines
     */
    public static function slowest(array $lines): int
    {
        return $lines === [] ? 0 : max(array_map(fn (array $line) => $line['minutes'], $lines));
    }

    /**
     * @param  list<array{minutes: int, quantity: int}>  $lines
     * @param  list<int>  $weekendDays  ISO-8601 weekdays (1 = Monday … 7 = Sunday)
     * @return array<string, float>
     */
    public static function vector(array $lines, int $queue, float $v1, CarbonInterface $localTime, array $weekendDays): array
    {
        $units = 0;
        $work = 0;
        foreach ($lines as $line) {
            $units += $line['quantity'];
            $work += $line['minutes'] * $line['quantity'];
        }
        $angle = 2 * M_PI * ($localTime->hour + $localTime->minute / 60) / 24;

        return [
            'v1' => $v1,
            'units' => (float) $units,
            'lines' => (float) count($lines),
            'slowest' => (float) self::slowest($lines),
            'sum_minutes' => (float) $work,
            'queue' => (float) $queue,
            'hour_sin' => sin($angle),
            'hour_cos' => cos($angle),
            'weekend' => in_array($localTime->dayOfWeekIso, $weekendDays, true) ? 1.0 : 0.0,
        ];
    }

    /**
     * @param  array<string, float>  $features
     * @return list<float>
     */
    public static function row(array $features): array
    {
        return array_map(fn (string $name) => $features[$name] ?? 0.0, self::NAMES);
    }
}
