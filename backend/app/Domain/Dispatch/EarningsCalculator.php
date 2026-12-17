<?php

namespace App\Domain\Dispatch;

use App\Domain\Branches\Models\Branch;
use App\Domain\Drivers\Enums\EarningType;
use Carbon\CarbonImmutable;

/**
 * Trip pay: base + per_km·distance_km + per_extra_order·(orders − 1)
 * + (peak ? peak_bonus : 0), from the company's Driver pay settings.
 * Peak hours are read in the branch's timezone.
 */
final class EarningsCalculator
{
    /**
     * @return array<string, int> amount per EarningType value (zero parts left out, base always present)
     */
    public function breakdown(Branch $branch, int $ordersCount, float $distanceKm, CarbonImmutable $at): array
    {
        $settings = DispatchSettings::for($branch);

        $parts = [
            EarningType::Base->value => $settings->payBase,
            EarningType::Distance->value => (int) round($settings->payPerKm * max(0.0, $distanceKm)),
            EarningType::PerOrder->value => $settings->payPerExtraOrder * max(0, $ordersCount - 1),
            EarningType::PeakBonus->value => self::isPeak($settings->peakHours, $at, $branch->timezone) ? $settings->payPeakBonus : 0,
        ];

        return array_filter($parts, fn (int $amount, string $type) => $amount !== 0 || $type === EarningType::Base->value, ARRAY_FILTER_USE_BOTH);
    }

    public function total(Branch $branch, int $ordersCount, float $distanceKm, CarbonImmutable $at): int
    {
        return array_sum($this->breakdown($branch, $ordersCount, $distanceKm, $at));
    }

    /**
     * Whether $at falls in one of the hour ranges ("12-14,19-23", end
     * exclusive; "22-2" wraps past midnight; "11:30-14" takes minutes).
     */
    public static function isPeak(string $ranges, CarbonImmutable $at, string $timezone): bool
    {
        $local = $at->setTimezone($timezone);
        $minute = $local->hour * 60 + $local->minute;

        foreach (explode(',', $ranges) as $range) {
            $bounds = array_map('trim', explode('-', trim($range)));
            if (count($bounds) !== 2) {
                continue;
            }
            $from = self::minutes($bounds[0]);
            $to = self::minutes($bounds[1]);
            if ($from === null || $to === null || $from === $to) {
                continue;
            }

            $inside = $from < $to
                ? $minute >= $from && $minute < $to
                : $minute >= $from || $minute < $to;
            if ($inside) {
                return true;
            }
        }

        return false;
    }

    private static function minutes(string $value): ?int
    {
        if (preg_match('/^(\d{1,2})(?::(\d{2}))?$/', $value, $m) !== 1) {
            return null;
        }
        $hours = (int) $m[1];
        $minutes = isset($m[2]) ? (int) $m[2] : 0;

        return $hours <= 24 && $minutes < 60 ? min(1440, $hours * 60 + $minutes) : null;
    }
}
