<?php

namespace App\Domain\Dispatch;

use App\Domain\Branches\Models\Branch;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Enums\OfferWithdrawReason;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Events\OfferMade;
use App\Domain\Dispatch\Events\OfferWithdrawn;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\Presenters\OfferPresenter;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Offers a trip to the best driver, one at a time.
 *
 * Candidates: the company's drivers seen within 90 s inside the trip's
 * search radius that are `available` (or on a trip from the same branch the
 * new orders could be batched into), have no other open offer, haven't
 * declined, missed or lost this trip before, and (for cash trips) would stay
 * within their cash limit. The lowest CandidateScorer score wins.
 *
 * Every 3 misses (declines and timeouts) widen the search radius by
 * radius_step_km, up to max_radius_km. With nobody inside the radius there
 * is no one to miss, so the radius grows by time instead: a step for every
 * offer window the trip has waited since dispatch.
 */
final class OfferCascade
{
    public const MISSES_PER_STEP = 3;

    public function __construct(
        private readonly DriverLocator $locator,
        private readonly CandidateScorer $scorer,
        private readonly Batcher $batcher,
        private readonly EarningsCalculator $earnings,
    ) {}

    /**
     * Offer the trip to the best candidate. With nobody to offer it to, an
     * offering trip falls back to pending and null is returned.
     */
    public function offer(Trip $trip, CarbonImmutable $now): ?DriverOffer
    {
        return DB::transaction(function () use ($trip, $now) {
            $locked = Trip::withoutGlobalScopes()->lockForUpdate()->findOrFail($trip->id);
            if (! $locked->status->isUnassigned() || $locked->pendingOffer() !== null) {
                $trip->setRawAttributes($locked->getAttributes(), true);

                return null;
            }

            $branch = Branch::withoutGlobalScopes()->with('brand', 'company')->findOrFail($locked->branch_id);
            $orders = Order::withoutGlobalScopes()->where('trip_id', $locked->id)->orderBy('trip_sequence')->get();
            if ($orders->isEmpty()) {
                return null;
            }

            $best = $this->best($locked, $branch, array_values($orders->all()), $now);
            if ($best === null && $this->widenEmptySearch($locked, $branch, $now)) {
                $best = $this->best($locked, $branch, array_values($orders->all()), $now);
            }
            if ($best === null) {
                if ($locked->status === TripStatus::Offering) {
                    $locked->forceFill(['status' => TripStatus::Pending])->save();
                }
                $trip->setRawAttributes($locked->getAttributes(), true);

                return null;
            }

            $settings = DispatchSettings::for($branch);
            $earnings = $this->earnings->total($branch, $orders->count(), (float) $locked->distance_km, $now);
            $offer = DriverOffer::query()->create([
                'trip_id' => $locked->id,
                'driver_id' => $best->driver->id,
                'status' => OfferStatus::Pending,
                'score' => $best->score,
                'eta_to_branch_s' => $best->etaSeconds,
                'earnings' => $earnings,
                'expires_at' => $now->addSeconds($settings->offerTimeoutSeconds),
            ])->refresh();
            $offer->setRelation('trip', $locked);

            $locked->forceFill(['status' => TripStatus::Offering, 'earnings' => $earnings])->save();
            $trip->setRawAttributes($locked->getAttributes(), true);

            OfferMade::dispatch($best->driver->user_id, $offer->id, $locked->id, OfferPresenter::present($offer));

            return $offer;
        });
    }

    /**
     * The scored candidates for a trip, best first.
     *
     * @param  list<Order>  $orders
     * @return list<Candidate>
     */
    public function candidates(Trip $trip, Branch $branch, array $orders, CarbonImmutable $now): array
    {
        $nearby = $this->locator->nearby($trip->company_id, $branch->lat, $branch->lng, $trip->search_radius_km, $now);
        if ($nearby === []) {
            return [];
        }

        $distances = [];
        foreach ($nearby as $row) {
            $distances[$row['driver_id']] = $row['distance_km'];
        }

        // A driver who declined is never asked again for this trip. One who
        // let the offer run out (or had it withdrawn) is asked again after
        // reoffer_after_minutes: with few drivers on shift, a missed buzz
        // must not leave the order without anyone to offer it to.
        $askAgainFrom = $now->subMinutes(DispatchSettings::for($branch)->reofferAfterMinutes);
        $excluded = DriverOffer::query()
            ->where('trip_id', $trip->id)
            ->where(fn ($q) => $q
                ->where('status', OfferStatus::Declined)
                ->orWhere(fn ($q) => $q
                    ->whereIn('status', [OfferStatus::Expired, OfferStatus::Withdrawn])
                    ->where('updated_at', '>', $askAgainFrom)))
            ->pluck('driver_id')
            ->all();
        $busy = DriverOffer::query()
            ->whereIn('driver_id', array_keys($distances))
            ->where('status', OfferStatus::Pending)
            ->where('expires_at', '>', $now)
            ->pluck('driver_id')
            ->all();

        $cash = array_sum(array_map(fn (Order $o) => $o->payment_method === PaymentMethod::Cash ? $o->total : 0, $orders));
        $route = $this->batcher->sequence($branch, $orders);
        $bearing = $route === [] ? null : $this->batcher->bearingFrom($branch, $route[0]);

        $drivers = Driver::withoutGlobalScopes()
            ->whereIn('id', array_keys($distances))
            ->whereNotIn('id', [...$excluded, ...$busy])
            ->get();

        $candidates = [];
        foreach ($drivers as $driver) {
            if ($cash > 0 && $driver->cash_limit !== null && $driver->cash_in_hand + $cash > $driver->cash_limit) {
                continue;
            }

            $activeOrders = 0;
            if ($driver->status === DriverStatus::OnTrip) {
                $activeOrders = $this->batchableLoad($driver, $branch, $orders);
                if ($activeOrders === null) {
                    continue;
                }
            } elseif ($driver->status !== DriverStatus::Available) {
                continue;
            }

            $candidates[] = $this->scorer->score($driver, $distances[$driver->id], $activeOrders, $bearing, $now);
        }

        usort($candidates, fn (Candidate $a, Candidate $b) => [$a->score, $a->distanceKm, $a->driver->id] <=> [$b->score, $b->distanceKm, $b->driver->id]);

        return $candidates;
    }

    /**
     * The offer timed out: mark it, count the miss, tell the driver.
     */
    public function expire(DriverOffer $offer): void
    {
        DB::transaction(function () use ($offer) {
            $locked = DriverOffer::query()->lockForUpdate()->findOrFail($offer->id);
            if ($locked->status !== OfferStatus::Pending) {
                return;
            }
            $locked->forceFill(['status' => OfferStatus::Expired])->save();

            $trip = Trip::withoutGlobalScopes()->lockForUpdate()->findOrFail($locked->trip_id);
            if ($trip->status === TripStatus::Offering) {
                $trip->status = TripStatus::Pending;
            }
            $this->miss($trip);

            $userId = (int) Driver::withoutGlobalScopes()->whereKey($locked->driver_id)->value('user_id');
            OfferWithdrawn::dispatch($userId, $locked->id, OfferWithdrawReason::Expired);
            $offer->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Count a declined or expired offer; every third widens the search.
     * Saves the trip.
     */
    public function miss(Trip $trip): void
    {
        $trip->misses = min(255, $trip->misses + 1);

        if ($trip->misses % self::MISSES_PER_STEP === 0) {
            $branch = Branch::withoutGlobalScopes()->findOrFail($trip->branch_id);
            $settings = DispatchSettings::for($branch);
            $trip->search_radius_km = min($settings->maxRadiusKm, $trip->search_radius_km + $settings->radiusStepKm);
        }

        $trip->save();
    }

    /**
     * Nobody inside the radius: it grows a radius_step_km for every offer
     * window the trip has waited since dispatch, up to max_radius_km, as
     * missed offers would have grown it. Saves the trip; true when it grew.
     */
    private function widenEmptySearch(Trip $trip, Branch $branch, CarbonImmutable $now): bool
    {
        $settings = DispatchSettings::for($branch);
        if ($trip->search_radius_km >= $settings->maxRadiusKm) {
            return false;
        }

        $waited = max(0, (int) $trip->dispatch_at->diffInSeconds($now));
        $windows = intdiv($waited, $settings->offerTimeoutSeconds);
        $radius = min($settings->maxRadiusKm, $settings->searchRadiusKm + $windows * $settings->radiusStepKm);
        if ($radius <= $trip->search_radius_km) {
            return false;
        }

        $trip->forceFill(['search_radius_km' => $radius])->save();

        return true;
    }

    /**
     * @param  list<Order>  $orders
     */
    private function best(Trip $trip, Branch $branch, array $orders, CarbonImmutable $now): ?Candidate
    {
        return $this->candidates($trip, $branch, $orders, $now)[0] ?? null;
    }

    /**
     * A driver already on a trip from this branch counts only when the new
     * orders could be batched into that trip. Returns their open order
     * count, or null when they don't qualify.
     *
     * @param  list<Order>  $orders
     */
    private function batchableLoad(Driver $driver, Branch $branch, array $orders): ?int
    {
        $current = $driver->activeTrip();
        if ($current === null || $current->branch_id !== $branch->id) {
            return null;
        }

        $settings = DispatchSettings::for($branch);
        $tripOrders = array_values(Order::withoutGlobalScopes()->where('trip_id', $current->id)->get()->all());
        foreach ($orders as $order) {
            if (! $this->batcher->canJoin($current, $tripOrders, $order, $branch, $settings)) {
                return null;
            }
            $tripOrders[] = $order;
        }

        return count($tripOrders) - count($orders);
    }
}
