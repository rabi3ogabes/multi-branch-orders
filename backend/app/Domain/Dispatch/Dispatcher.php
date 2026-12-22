<?php

namespace App\Domain\Dispatch;

use App\Domain\Branches\Models\Branch;
use App\Domain\Dispatch\Enums\AlertReason;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Enums\WithdrawReason;
use App\Domain\Dispatch\Events\DispatchAlert;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverLocation;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Just-in-time driver dispatch. `dispatch:tick` runs sweep() every 10 s.
 *
 * 1. Plan: a delivery order (accepted/preparing/ready, no trip yet) is due a
 *    driver at dispatch_at = ready_at − median driver ETA − arrival buffer.
 *    Then it joins a compatible trip (Batcher) or starts a new one.
 * 2. Offer: expired offers count as misses; every trip without a driver or
 *    an open offer is offered to the best candidate (OfferCascade).
 * 3. Alert: a trip still without a driver alert_after_minutes after its
 *    first dispatch_at alerts HQ once.
 * 4. Reassign: a driver silent for reassign_offline_seconds, or (before
 *    reaching the branch) more than 1 km away and no closer for
 *    reassign_stalled_minutes, loses the trip. Picked-up trips only alert,
 *    and so does a stalled driver whom staff picked by hand: that choice
 *    is the branch's, HQ is told and can re-dispatch.
 */
final class Dispatcher
{
    /** Minutes assumed for a driver to reach the branch when none is near. */
    public const DEFAULT_ETA_SECONDS = 300;

    /** Beyond this, a driver who isn't getting closer is stalled. */
    public const STALL_MIN_DISTANCE_KM = 1.0;

    /** Getting this much closer counts as moving towards the branch. */
    private const STALL_PROGRESS_KM = 0.05;

    public function __construct(
        private readonly DriverLocator $locator,
        private readonly Batcher $batcher,
        private readonly OfferCascade $cascade,
        private readonly TripFlow $flow,
    ) {}

    /**
     * @return array{planned: int, trips: int, offered: int, expired: int, alerted: int, reassigned: int}
     */
    public function sweep(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $tally = ['planned' => 0, 'trips' => 0, 'offered' => 0, 'expired' => 0, 'alerted' => 0, 'reassigned' => 0];

        $this->plan($now, $tally);
        $this->offer($now, $tally);
        $this->alert($now, $tally);
        $this->reassign($now, $tally);

        return [
            'planned' => $tally['planned'],
            'trips' => $tally['trips'],
            'offered' => $tally['offered'],
            'expired' => $tally['expired'],
            'alerted' => $tally['alerted'],
            'reassigned' => $tally['reassigned'],
        ];
    }

    /**
     * When an order is due a driver, at the branch's current driver ETA.
     */
    public function dispatchAt(Order $order, Branch $branch, CarbonImmutable $now): CarbonImmutable
    {
        $settings = DispatchSettings::for($branch);

        return $this->readyAt($order, $now)
            ->subSeconds($this->medianEtaSeconds($branch, $settings, $now))
            ->subMinutes($settings->arrivalBufferMinutes);
    }

    /**
     * When the food is (or is expected to be) ready: the kitchen's actual
     * "ready" wins over the prediction.
     */
    public function readyAt(Order $order, CarbonImmutable $now): CarbonImmutable
    {
        return $order->ready_actual_at ?? $order->ready_at ?? $now;
    }

    /**
     * Median ETA to the branch of the available drivers within the search
     * radius, or 5 minutes when there are none.
     */
    public function medianEtaSeconds(Branch $branch, DispatchSettings $settings, CarbonImmutable $now): int
    {
        $nearby = $this->locator->nearby($branch->company_id, $branch->lat, $branch->lng, $settings->searchRadiusKm, $now);
        if ($nearby === []) {
            return self::DEFAULT_ETA_SECONDS;
        }

        $available = Driver::withoutGlobalScopes()
            ->whereIn('id', array_column($nearby, 'driver_id'))
            ->where('status', DriverStatus::Available)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $etas = [];
        foreach ($nearby as $row) {
            if (in_array($row['driver_id'], $available, true)) {
                $etas[] = Geo::etaSeconds($row['distance_km']);
            }
        }
        if ($etas === []) {
            return self::DEFAULT_ETA_SECONDS;
        }

        sort($etas);
        $mid = intdiv(count($etas), 2);

        return count($etas) % 2 === 1 ? $etas[$mid] : intdiv($etas[$mid - 1] + $etas[$mid], 2);
    }

    /**
     * @param  array<string, int>  $tally
     */
    private function plan(CarbonImmutable $now, array &$tally): void
    {
        $orders = Order::withoutGlobalScopes()
            ->where('type', OrderType::Delivery)
            ->whereIn('status', [OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Ready])
            ->whereNull('trip_id')
            ->orderBy('ready_at')
            ->orderBy('id')
            ->get();
        if ($orders->isEmpty()) {
            return;
        }

        $branches = Branch::withoutGlobalScopes()
            ->whereIn('id', $orders->pluck('branch_id')->unique())
            ->where('is_active', true)
            ->get()
            ->keyBy('id');
        $etaByBranch = [];
        /** @var array<int, list<array{trip: Trip, orders: EloquentCollection<int, Order>}>> $openTrips */
        $openTrips = [];

        foreach ($orders as $order) {
            $branch = $branches->get($order->branch_id);
            if ($branch === null) {
                continue;
            }

            $settings = DispatchSettings::for($branch);
            $eta = $etaByBranch[$branch->id] ??= $this->medianEtaSeconds($branch, $settings, $now);
            $dispatchAt = $this->readyAt($order, $now)->subSeconds($eta)->subMinutes($settings->arrivalBufferMinutes);
            if ($now->lessThan($dispatchAt)) {
                continue;
            }

            $openTrips[$branch->id] ??= $this->openTrips($branch);
            $trip = $this->joinableTrip($order, $branch, $settings, $openTrips[$branch->id]);
            if ($trip === null) {
                $trip = Trip::withoutGlobalScopes()->create([
                    'company_id' => $branch->company_id,
                    'branch_id' => $branch->id,
                    'status' => TripStatus::Pending,
                    // The sweep runs every 10 s, so this is the computed
                    // dispatch time, or the moment an early-ready order
                    // became dispatchable (the HQ alert counts from here).
                    'dispatch_at' => $now,
                    'search_radius_km' => $settings->searchRadiusKm,
                ])->refresh();
                $tally['trips']++;
            }

            $this->flow->addOrder($trip, $order, $now);
            // The branch's trips changed: read them again for its next order.
            unset($openTrips[$branch->id]);
            $tally['planned']++;
        }
    }

    /**
     * The branch's trips still taking orders, with their orders, in two
     * queries whatever their number.
     *
     * @return list<array{trip: Trip, orders: EloquentCollection<int, Order>}>
     */
    private function openTrips(Branch $branch): array
    {
        $trips = Trip::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->whereIn('status', [TripStatus::Pending, TripStatus::Offering, TripStatus::Assigned])
            ->orderBy('id')
            ->get();
        if ($trips->isEmpty()) {
            return [];
        }

        $orders = Order::withoutGlobalScopes()->whereIn('trip_id', $trips->modelKeys())->orderBy('id')->get()->groupBy('trip_id');

        return array_values($trips->map(fn (Trip $trip) => [
            'trip' => $trip,
            'orders' => new EloquentCollection($orders->get($trip->id)?->all() ?? []),
        ])->all());
    }

    /**
     * @param  list<array{trip: Trip, orders: EloquentCollection<int, Order>}>  $openTrips
     */
    private function joinableTrip(Order $order, Branch $branch, DispatchSettings $settings, array $openTrips): ?Trip
    {
        foreach ($openTrips as ['trip' => $trip, 'orders' => $tripOrders]) {
            if ($this->batcher->canJoin($trip, $tripOrders, $order, $branch, $settings)) {
                return $trip;
            }
        }

        return null;
    }

    /**
     * @param  array<string, int>  $tally
     */
    private function offer(CarbonImmutable $now, array &$tally): void
    {
        DriverOffer::query()
            ->where('status', OfferStatus::Pending)
            ->where('expires_at', '<=', $now)
            ->orderBy('id')
            ->get()
            ->each(function (DriverOffer $offer) use (&$tally) {
                $this->cascade->expire($offer);
                $tally['expired']++;
            });

        Trip::withoutGlobalScopes()
            ->where('status', TripStatus::Pending)
            ->whereNull('driver_id')
            ->orderBy('dispatch_at')
            ->orderBy('id')
            ->get()
            ->each(function (Trip $trip) use ($now, &$tally) {
                if ($this->cascade->offer($trip, $now) !== null) {
                    $tally['offered']++;
                }
            });
    }

    /**
     * @param  array<string, int>  $tally
     */
    private function alert(CarbonImmutable $now, array &$tally): void
    {
        Trip::withoutGlobalScopes()
            ->whereIn('status', [TripStatus::Pending, TripStatus::Offering])
            ->whereNull('driver_id')
            ->whereNull('alerted_at')
            ->with(['branch' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy('id')
            ->get()
            ->each(function (Trip $trip) use ($now, &$tally) {
                $branch = $trip->branch ?? Branch::withoutGlobalScopes()->findOrFail($trip->branch_id);
                $after = DispatchSettings::for($branch)->alertAfterMinutes;
                if ($now->lessThan($trip->dispatch_at->addMinutes($after))) {
                    return;
                }

                $reason = $trip->misses > 0 ? AlertReason::OfferMisses : AlertReason::NoDriver;
                $this->raise($trip, $reason, $now);
                $tally['alerted']++;
            });
    }

    /**
     * @param  array<string, int>  $tally
     */
    private function reassign(CarbonImmutable $now, array &$tally): void
    {
        $trips = Trip::withoutGlobalScopes()
            ->whereIn('status', [TripStatus::Assigned, TripStatus::AtBranch, TripStatus::PickedUp])
            ->whereNotNull('driver_id')
            ->orderBy('id')
            ->get();
        if ($trips->isEmpty()) {
            return;
        }

        // Drivers and branches of every trip in one query each.
        $drivers = Driver::withoutGlobalScopes()->whereIn('id', $trips->pluck('driver_id')->unique()->values()->all())->get()->keyBy('id');
        $branches = Branch::withoutGlobalScopes()->whereIn('id', $trips->pluck('branch_id')->unique()->values()->all())->get()->keyBy('id');

        foreach ($trips as $trip) {
            $driver = $drivers->get($trip->driver_id);
            $branch = $branches->get($trip->branch_id);
            if ($driver === null || $branch === null) {
                continue;
            }
            $settings = DispatchSettings::for($branch);
            $offline = ! $driver->seenWithin($settings->reassignOfflineSeconds, $now);

            if ($trip->status === TripStatus::PickedUp) {
                if ($offline && $trip->alerted_at === null) {
                    $this->raise($trip, AlertReason::DriverOffline, $now);
                    $tally['alerted']++;
                }

                continue;
            }

            if ($offline) {
                $this->flow->withdraw($trip, WithdrawReason::DriverOffline, $now);
                $tally['reassigned']++;

                continue;
            }
            $handPicked = $trip->assigned_by !== null;
            if ($trip->status !== TripStatus::Assigned || ($handPicked && $trip->alerted_at !== null)
                || ! $this->stalled($trip, $driver, $branch, $settings, $now)) {
                continue;
            }
            if (! $handPicked) {
                $this->flow->withdraw($trip, WithdrawReason::DriverStalled, $now);
                $tally['reassigned']++;
            } else {
                $this->raise($trip, AlertReason::DriverStalled, $now);
                $tally['alerted']++;
            }
        }
    }

    /**
     * More than 1 km from the branch and no closer than
     * reassign_stalled_minutes ago, judged from the location history.
     */
    public function stalled(Trip $trip, Driver $driver, Branch $branch, DispatchSettings $settings, CarbonImmutable $now): bool
    {
        if (! $driver->hasLocation() || $trip->assigned_at === null) {
            return false;
        }
        $windowStart = $now->subMinutes($settings->reassignStalledMinutes);
        if ($trip->assigned_at->greaterThan($windowStart)) {
            return false;
        }

        $current = Geo::distanceKm((float) $driver->last_lat, (float) $driver->last_lng, $branch->lat, $branch->lng);
        if ($current <= self::STALL_MIN_DISTANCE_KM) {
            return false;
        }

        $reference = DriverLocation::query()
            ->where('driver_id', $driver->id)
            ->where('recorded_at', '<=', $windowStart)
            ->orderByDesc('recorded_at')
            ->first()
            ?? DriverLocation::query()
                ->where('driver_id', $driver->id)
                ->where('recorded_at', '>=', $trip->assigned_at)
                ->orderBy('recorded_at')
                ->first();
        if ($reference === null) {
            return false;
        }

        $before = Geo::distanceKm($reference->lat, $reference->lng, $branch->lat, $branch->lng);

        return $current > $before - self::STALL_PROGRESS_KM;
    }

    private function raise(Trip $trip, AlertReason $reason, CarbonImmutable $now): void
    {
        DB::transaction(function () use ($trip, $reason, $now) {
            $trip->forceFill(['alerted_at' => $now, 'alert_reason' => $reason])->save();
            DispatchAlert::dispatch($trip->company_id, $trip->id, $trip->branch_id, $reason, $now);
        });
    }
}
