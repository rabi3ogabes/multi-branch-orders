<?php

namespace App\Domain\Dispatch;

use App\Domain\Branches\Models\Branch;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Drivers\Enums\EarningType;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverEarning;
use App\Domain\Drivers\Models\DriverShift;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;

/**
 * A driver's pay for today or this week, in the company's timezone (the
 * week starts on Sunday, as the Saudi working week does).
 */
final class EarningsReport
{
    public const TODAY = 'today';

    public const WEEK = 'week';

    /**
     * @return array<string, mixed>
     */
    public function for(Driver $driver, string $period, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $driver->loadMissing('company');
        $timezone = $driver->company->timezone ?: 'Asia/Riyadh';
        $local = $now->setTimezone($timezone);

        [$from, $to] = $period === self::WEEK
            ? [$local->startOfWeek(CarbonImmutable::SUNDAY), $local->startOfWeek(CarbonImmutable::SUNDAY)->addWeek()]
            : [$local->startOfDay(), $local->startOfDay()->addDay()];
        [$fromUtc, $toUtc] = [$from->utc(), $to->utc()];

        $byType = array_fill_keys(array_map(fn (EarningType $t) => $t->value, EarningType::cases()), 0);
        DriverEarning::withoutGlobalScopes()
            ->where('driver_id', $driver->id)
            ->where('earned_at', '>=', $fromUtc)
            ->where('earned_at', '<', $toUtc)
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type')
            ->each(function (mixed $total, mixed $type) use (&$byType) {
                $byType[(string) $type] = (int) $total;
            });

        $trips = Trip::withoutGlobalScopes()
            ->where('driver_id', $driver->id)
            ->where('status', TripStatus::Completed)
            ->where('completed_at', '>=', $fromUtc)
            ->where('completed_at', '<', $toUtc)
            ->orderByDesc('completed_at')
            ->get();
        $orderCounts = Order::withoutGlobalScopes()
            ->whereIn('trip_id', $trips->modelKeys())
            ->selectRaw('trip_id, COUNT(*) as n')
            ->groupBy('trip_id')
            ->pluck('n', 'trip_id');
        $branches = Branch::withoutGlobalScopes()->whereIn('id', $trips->pluck('branch_id')->unique())->get()->keyBy('id');

        $online = DriverShift::withoutGlobalScopes()
            ->where('driver_id', $driver->id)
            ->where('started_at', '<', $toUtc)
            ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $fromUtc))
            ->get()
            ->sum(fn (DriverShift $shift) => $shift->minutesWithin($fromUtc, $toUtc, $now));

        return [
            'period' => $period,
            'from' => $fromUtc->toIso8601ZuluString(),
            'to' => $toUtc->toIso8601ZuluString(),
            'currency' => $driver->company->currency,
            'total' => array_sum($byType),
            'trips_count' => $trips->count(),
            'orders_count' => (int) $orderCounts->sum(),
            'distance_km' => round((float) $trips->sum('distance_km'), 1),
            'online_minutes' => (int) $online,
            'by_type' => $byType,
            'trips' => $trips->map(fn (Trip $trip) => [
                'trip_id' => $trip->id,
                'completed_at' => $trip->completed_at?->toIso8601ZuluString(),
                'branch' => $branches->get($trip->branch_id)?->localized('name') ?? '',
                'orders_count' => (int) ($orderCounts[$trip->id] ?? 0),
                'distance_km' => $trip->distance_km,
                'earnings' => $trip->earnings,
            ])->values()->all(),
        ];
    }
}
