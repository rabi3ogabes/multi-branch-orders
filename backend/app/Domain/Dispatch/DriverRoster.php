<?php

namespace App\Domain\Dispatch;

use App\Domain\Branches\Models\Branch;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;

/**
 * The drivers a branch can hand an order to, with what each is carrying
 * now: who to pick at a glance, before assigning by hand.
 *
 * Assignable: an available driver, or one already collecting from this
 * branch who hasn't picked up yet (the order joins their trip), whose phone
 * is reporting: one silent longer than dispatch.reassign_offline_seconds
 * would lose the trip again at the next sweep.
 */
final class DriverRoster
{
    public const BUSY_ELSEWHERE = 'elsewhere';

    public const BUSY_ON_ROAD = 'on_road';

    /** Free, but the phone hasn't reported lately (app closed, no signal). */
    public const BUSY_NOT_REPORTING = 'not_reporting';

    /**
     * Online drivers of the branch's company, best pick first: assignable
     * before busy, live before silent, nearest first.
     *
     * @return list<array{driver: Driver, km: float|null, active_orders: int, live: bool, here: bool, assignable: bool, busy: string|null}>
     */
    public static function forBranch(Branch $branch, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        $drivers = Driver::withoutGlobalScopes()->with('user')
            ->where('company_id', $branch->company_id)
            ->where('active', true)
            ->where('status', '!=', DriverStatus::Offline->value)
            ->get();
        if ($drivers->isEmpty()) {
            return [];
        }

        /** @var array<int, int> $orders driver user id → orders they carry */
        $orders = Order::withoutGlobalScopes()
            ->whereIn('driver_id', $drivers->pluck('user_id')->all())
            ->whereIn('status', array_map(fn (OrderStatus $s) => $s->value, self::carrying()))
            ->selectRaw('driver_id, count(*) as total')
            ->groupBy('driver_id')
            ->pluck('total', 'driver_id')
            ->map(fn (mixed $n): int => (int) $n)
            ->all();

        $trips = Trip::withoutGlobalScopes()
            ->whereIn('driver_id', $drivers->pluck('id')->all())
            ->whereIn('status', TripStatus::driverActive())
            ->orderBy('id')
            ->get()
            ->unique('driver_id')
            ->keyBy('driver_id');

        $window = LocatorWindow::seconds();
        $reportingWithin = DispatchSettings::for($branch)->reassignOfflineSeconds;
        $rows = [];
        foreach ($drivers as $driver) {
            $trip = $trips->get($driver->id);
            $here = $trip instanceof Trip && $trip->branch_id === $branch->id;
            $collecting = $here && in_array($trip->status, [TripStatus::Assigned, TripStatus::AtBranch], true);
            $free = $driver->status === DriverStatus::Available || $collecting;
            $assignable = $free && self::reporting($driver, $reportingWithin, $now);

            $rows[] = [
                'driver' => $driver,
                'km' => $driver->hasLocation()
                    ? round(Geo::distanceKm((float) $driver->last_lat, (float) $driver->last_lng, $branch->lat, $branch->lng), 1)
                    : null,
                'active_orders' => $orders[$driver->user_id] ?? 0,
                'live' => $driver->seenWithin($window, $now),
                'here' => $here,
                'assignable' => $assignable,
                'busy' => match (true) {
                    $assignable => null,
                    ! $free => $here ? self::BUSY_ON_ROAD : self::BUSY_ELSEWHERE,
                    default => self::BUSY_NOT_REPORTING,
                },
            ];
        }

        usort($rows, fn (array $a, array $b) => [! $a['assignable'], ! $a['live'], $a['km'] ?? PHP_FLOAT_MAX]
            <=> [! $b['assignable'], ! $b['live'], $b['km'] ?? PHP_FLOAT_MAX]);

        return $rows;
    }

    /** The phone reported within $seconds: a trip given now won't be taken back for silence. */
    public static function reporting(Driver $driver, int $seconds, CarbonImmutable $now): bool
    {
        return $driver->seenWithin($seconds, $now);
    }

    /**
     * Statuses of an order a driver has taken and not finished.
     *
     * @return list<OrderStatus>
     */
    public static function carrying(): array
    {
        return [
            OrderStatus::DriverAssigned, OrderStatus::DriverAtBranch, OrderStatus::PickedUp,
            OrderStatus::OnTheWay, OrderStatus::Arrived,
        ];
    }
}
