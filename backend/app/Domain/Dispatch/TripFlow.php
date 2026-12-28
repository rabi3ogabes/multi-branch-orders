<?php

namespace App\Domain\Dispatch;

use App\Domain\Branches\Models\Branch;
use App\Domain\Dispatch\Enums\FailReason;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Enums\OfferWithdrawReason;
use App\Domain\Dispatch\Enums\ProofMethod;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Enums\WithdrawReason;
use App\Domain\Dispatch\Events\DispatchAlert;
use App\Domain\Dispatch\Events\OfferWithdrawn;
use App\Domain\Dispatch\Events\TripUpdated;
use App\Domain\Dispatch\Events\TripWithdrawn;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\Presenters\TripPresenter;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverEarning;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Domain\Orders\TransitionDenied;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Every step of a trip, for the driver API, the simulator and HQ.
 *
 * Order statuses only ever change through OrderStateMachine (as the driver,
 * or as the system). Steps the trip or order has already passed return the
 * current trip instead of failing, so the app's offline queue can replay
 * them safely.
 *
 *   accept → arrivedAtBranch → pickup → arrivedAtCustomer → deliver | fail
 */
final class TripFlow
{
    public function __construct(
        private readonly OrderStateMachine $machine,
        private readonly OfferCascade $cascade,
        private readonly Batcher $batcher,
        private readonly EarningsCalculator $earnings,
        private readonly CashLedger $cash,
        private readonly ShiftService $shifts,
        private readonly Cache $cache,
    ) {}

    /**
     * The driver takes the offered trip.
     *
     * @throws DispatchError 409 errors.offer for an expired, withdrawn or someone else's offer
     */
    public function accept(Driver $driver, DriverOffer $offer, ?CarbonImmutable $now = null): Trip
    {
        $now ??= CarbonImmutable::now();

        if ($offer->driver_id !== $driver->id) {
            throw DispatchError::offer();
        }
        if ($offer->status === OfferStatus::Accepted) {
            $trip = Trip::withoutGlobalScopes()->findOrFail($offer->trip_id);
            if ($trip->driver_id === $driver->id) {
                return $trip;
            }
            $merged = $driver->activeTrip();
            if ($merged !== null) {
                return $merged;
            }
        }
        if (! $offer->isOpenAt($now)) {
            throw DispatchError::offer();
        }

        $trip = DB::transaction(function () use ($driver, $offer, $now) {
            $lockedOffer = DriverOffer::query()->lockForUpdate()->findOrFail($offer->id);
            $trip = Trip::withoutGlobalScopes()->lockForUpdate()->findOrFail($lockedOffer->trip_id);
            $lockedDriver = Driver::withoutGlobalScopes()->lockForUpdate()->findOrFail($driver->id);
            if (! $lockedOffer->isOpenAt($now) || ! $trip->status->isUnassigned()) {
                throw DispatchError::offer();
            }

            $lockedOffer->forceFill(['status' => OfferStatus::Accepted, 'responded_at' => $now])->save();
            $offer->setRawAttributes($lockedOffer->getAttributes(), true);

            if ($lockedDriver->status === DriverStatus::OnTrip) {
                $current = $lockedDriver->activeTrip();
                if ($current === null || $current->branch_id !== $trip->branch_id) {
                    throw DispatchError::status();
                }

                return $this->merge($trip, $current, $lockedDriver, $now);
            }
            if ($lockedDriver->status !== DriverStatus::Available) {
                throw DispatchError::status();
            }

            return $this->assignTo($trip, $lockedDriver, $now, $this->driverActor($lockedDriver), null);
        });

        $driver->refresh();

        return $trip;
    }

    /**
     * The driver passes. The cascade moves straight on to the next driver.
     *
     * @throws DispatchError 409 errors.offer for someone else's or an already answered offer
     */
    public function decline(Driver $driver, DriverOffer $offer, ?string $reason = null, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();

        if ($offer->driver_id !== $driver->id) {
            throw DispatchError::offer();
        }
        if ($offer->status === OfferStatus::Declined) {
            return;
        }

        $trip = DB::transaction(function () use ($offer, $reason, $now) {
            $locked = DriverOffer::query()->lockForUpdate()->findOrFail($offer->id);
            if ($locked->status !== OfferStatus::Pending) {
                throw DispatchError::offer();
            }
            $locked->forceFill([
                'status' => OfferStatus::Declined,
                'responded_at' => $now,
                'decline_reason' => $reason === null ? null : mb_substr($reason, 0, 120),
            ])->save();
            $offer->setRawAttributes($locked->getAttributes(), true);

            $trip = Trip::withoutGlobalScopes()->lockForUpdate()->findOrFail($locked->trip_id);
            if ($trip->status === TripStatus::Offering) {
                $trip->status = TripStatus::Pending;
            }
            $this->cascade->miss($trip);

            return $trip;
        });

        if ($trip->status === TripStatus::Pending) {
            $this->cascade->offer($trip, $now);
        }
    }

    /**
     * @param  DriverFix|null  $fix  where the phone was at the tap; else the last upload
     *
     * @throws DispatchError 422 errors.location when not at the restaurant
     */
    public function arrivedAtBranch(Driver $driver, Trip $trip, ?CarbonImmutable $now = null, ?DriverFix $fix = null): Trip
    {
        $now ??= CarbonImmutable::now();
        $this->assertOwns($driver, $trip);

        if (in_array($trip->status, [TripStatus::AtBranch, TripStatus::PickedUp, TripStatus::Completed], true)) {
            return $trip;
        }
        if ($trip->status !== TripStatus::Assigned) {
            throw DispatchError::status();
        }
        ArrivalCheck::atBranch($driver, Branch::withoutGlobalScopes()->findOrFail($trip->branch_id), $fix, $now);

        DB::transaction(function () use ($driver, $trip, $now) {
            $actor = $this->driverActor($driver);
            $trip->forceFill(['status' => TripStatus::AtBranch, 'arrived_branch_at' => $now])->save();

            foreach ($this->orders($trip) as $order) {
                if ($order->status === OrderStatus::Ready) {
                    $this->machine->transition($order, OrderStatus::DriverAssigned, $actor);
                }
                if ($order->status === OrderStatus::DriverAssigned) {
                    $this->machine->transition($order, OrderStatus::DriverAtBranch, $actor);
                }
            }
        });

        return $this->updated($trip, null);
    }

    /**
     * @param  list<string>  $orderCodes  must match the trip's orders exactly
     *
     * @throws DispatchError 422 errors.order_codes, 409 when not everything is ready
     */
    public function pickup(Driver $driver, Trip $trip, array $orderCodes, ?CarbonImmutable $now = null): Trip
    {
        $now ??= CarbonImmutable::now();
        $this->assertOwns($driver, $trip);

        if (in_array($trip->status, [TripStatus::PickedUp, TripStatus::Completed], true)) {
            return $trip;
        }
        if ($trip->status !== TripStatus::AtBranch) {
            throw DispatchError::status(__('driver.errors.arrive_first'));
        }

        $orders = $this->orders($trip);
        $given = array_values(array_unique(array_map(fn (string $c) => strtoupper(trim($c)), $orderCodes)));
        $expected = array_map(fn (Order $o) => $o->code, $orders);
        sort($given);
        sort($expected);
        if ($given !== $expected) {
            throw DispatchError::orderCodes();
        }
        foreach ($orders as $order) {
            if ($order->status !== OrderStatus::DriverAtBranch) {
                throw DispatchError::notReady();
            }
        }

        DB::transaction(function () use ($driver, $trip, $orders, $now) {
            $actor = $this->driverActor($driver);
            foreach ($orders as $order) {
                $this->machine->transition($order, OrderStatus::PickedUp, $actor);
                $this->machine->transition($order, OrderStatus::OnTheWay, $actor);
            }
            $trip->forceFill(['status' => TripStatus::PickedUp, 'picked_up_at' => $now])->save();
        });

        return $this->updated($trip, null);
    }

    /**
     * @param  DriverFix|null  $fix  where the phone was at the tap; else the last upload
     *
     * @throws DispatchError 422 errors.location when not at the customer
     */
    public function arrivedAtCustomer(Driver $driver, Order $order, ?CarbonImmutable $now = null, ?DriverFix $fix = null): Trip
    {
        $now ??= CarbonImmutable::now();
        $trip = $this->tripOf($driver, $order);

        if (in_array($order->status, [OrderStatus::Arrived, OrderStatus::Delivered, OrderStatus::FailedDelivery], true)) {
            return $trip;
        }
        if ($order->status !== OrderStatus::OnTheWay) {
            throw DispatchError::status();
        }
        ArrivalCheck::atCustomer($driver, $order, $fix, $now);

        $this->machine->transition($order, OrderStatus::Arrived, $this->driverActor($driver));
        $order->forceFill(['arrived_at' => $now])->save();

        return $this->updated($trip, null);
    }

    /**
     * Delivered, with proof: the customer's 4-digit code or a photo, or simply
     * handed over where the admin turned the code off. Cash
     * orders record the amount collected.
     *
     * @throws DispatchError 422 errors.otp / errors.cash_collected / errors.photo / errors.location, 429 errors.otp when locked
     */
    public function deliver(
        Driver $driver,
        Order $order,
        ProofMethod $method,
        ?string $otp = null,
        ?UploadedFile $photo = null,
        ?int $cashCollected = null,
        ?CarbonImmutable $now = null,
        ?DriverFix $fix = null,
    ): Trip {
        $now ??= CarbonImmutable::now();
        $trip = $this->tripOf($driver, $order);

        if ($order->status === OrderStatus::Delivered) {
            return $trip;
        }
        if (! in_array($order->status, [OrderStatus::OnTheWay, OrderStatus::Arrived], true)) {
            throw DispatchError::status();
        }
        // Handing over without "arrived" first still has to happen at the door.
        if ($order->status === OrderStatus::OnTheWay) {
            ArrivalCheck::atCustomer($driver, $order, $fix, $now);
        }

        $isCash = $order->payment_method === PaymentMethod::Cash;
        if ($isCash && $cashCollected === null) {
            throw DispatchError::cash(required: true);
        }
        if (! $isCash && $cashCollected !== null) {
            throw DispatchError::cash(required: false);
        }

        $photoPath = null;
        $codeRequired = DeliveryCode::requiredFor($order);
        if ($method === ProofMethod::Handed) {
            if ($codeRequired) {
                throw DispatchError::codeRequired();
            }
        } elseif ($method === ProofMethod::Otp) {
            if ($codeRequired) {
                $this->checkOtp($order, (string) $otp);
            }
        } else {
            if ($photo === null) {
                throw DispatchError::photo();
            }
            $photoPath = $photo->storeAs('proofs/'.$order->company_id, $order->code.'.jpg', ['disk' => 'local']);
        }

        DB::transaction(function () use ($driver, $order, $trip, $method, $photoPath, $cashCollected, $isCash, $now) {
            $actor = $this->driverActor($driver);
            if ($order->status === OrderStatus::OnTheWay) {
                $this->machine->transition($order, OrderStatus::Arrived, $actor);
                $order->forceFill(['arrived_at' => $now])->save();
            }

            $meta = ['proof' => $method->value];
            if ($isCash) {
                $meta['cash_collected'] = $cashCollected;
                $meta['cash_expected'] = $order->total;
            }
            $this->machine->transition($order, OrderStatus::Delivered, $actor, $meta);
            $order->forceFill([
                'proof_method' => $method->value,
                'proof_photo_path' => $photoPath === false ? null : $photoPath,
                'cash_collected' => $isCash ? $cashCollected : null,
            ])->save();

            if ($isCash) {
                $this->cash->collect($driver, $order, $cashCollected);
                if ($cashCollected !== $order->total) {
                    Log::warning('dispatch.cash_mismatch', [
                        'order' => $order->code,
                        'expected' => $order->total,
                        'collected' => $cashCollected,
                        'driver_id' => $driver->id,
                    ]);
                }
            }

            $this->completeIfDone($trip, $driver, $now);
        });

        return $this->updated($trip, null);
    }

    public function fail(Driver $driver, Order $order, FailReason $reason, ?string $note = null, ?CarbonImmutable $now = null): Trip
    {
        $now ??= CarbonImmutable::now();
        $trip = $this->tripOf($driver, $order);

        if ($order->status === OrderStatus::FailedDelivery) {
            return $trip;
        }
        if (! in_array($order->status, [OrderStatus::OnTheWay, OrderStatus::Arrived], true)) {
            throw DispatchError::status();
        }

        DB::transaction(function () use ($driver, $order, $trip, $reason, $note, $now) {
            $this->machine->transition($order, OrderStatus::FailedDelivery, $this->driverActor($driver), array_filter([
                'reason' => $reason->value,
                'note' => $note === null ? null : mb_substr($note, 0, 500),
            ]));
            $order->forceFill(['failed_reason' => $reason->value])->save();

            $this->completeIfDone($trip, $driver, $now);
        });

        return $this->updated($trip, null);
    }

    /**
     * A manager sets an order's status by hand, and its trip follows. An
     * order that leaves with nobody assigned stops looking for a driver; with
     * a driver, the whole trip leaves together. A delivered cash order counts
     * as collected in full, and a finished trip pays and frees its driver.
     *
     * @param  OrderStatus  $seen  the status the manager was looking at
     * @param  array<string, mixed>  $meta  as for OrderStateMachine::transition()
     *
     * @throws TransitionDenied when the order has moved on since, or another order of its trip can't leave yet
     */
    public function setStatus(Order $order, OrderStatus $seen, OrderStatus $to, User $by, array $meta = [], ?CarbonImmutable $now = null): Order
    {
        $now ??= CarbonImmutable::now();
        $actor = Actor::staff($by);

        $trip = DB::transaction(function () use ($order, $seen, $to, $actor, $meta, $now) {
            $tripId = Order::withoutGlobalScopes()->findOrFail($order->id)->trip_id;
            $trip = $tripId === null ? null : Trip::withoutGlobalScopes()->lockForUpdate()->find($tripId);
            $locked = Order::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== $seen || $locked->trip_id !== $tripId) {
                throw TransitionDenied::between($locked->status, $to);
            }

            if ($trip !== null && $trip->driver_id === null) {
                if ($to->hasLeftBranch()) {
                    $this->detachOrder($locked, $now);
                }
                $trip = null;
            }
            if ($trip !== null && $to->hasLeftBranch() && in_array($trip->status, [TripStatus::Assigned, TripStatus::AtBranch], true)) {
                $this->leaveTogether($trip, $locked, $actor, $now);
            }

            $driver = $trip === null ? null : Driver::withoutGlobalScopes()->findOrFail((int) $trip->driver_id);
            $cash = $driver !== null && $to === OrderStatus::Delivered && $locked->payment_method === PaymentMethod::Cash;
            if ($cash) {
                $meta += ['cash_collected' => $locked->total, 'cash_expected' => $locked->total];
            }

            $this->machine->set($locked, $to, $actor, $meta);

            if ($cash) {
                $locked->forceFill(['cash_collected' => $locked->total])->save();
                $this->cash->collect($driver, $locked, $locked->total);
            }
            if ($to === OrderStatus::FailedDelivery) {
                $locked->forceFill(['failed_reason' => $meta['reason'] ?? null])->save();
            }
            if ($trip !== null && in_array($to, [OrderStatus::Delivered, OrderStatus::FailedDelivery], true)) {
                $this->completeIfDone($trip, $driver, $now);
            }
            $order->setRawAttributes($locked->getAttributes(), true);

            return $trip;
        });

        // A cancelled order leaves its trip by itself (SyncTripWithOrder).
        if ($trip !== null && ! $to->isCancellation()) {
            $this->updated($trip, null);
        }

        return $order->refresh();
    }

    /**
     * Put an order on a trip (the dispatcher's plan step). A trip that
     * already has a driver gives them the order straight away.
     */
    public function addOrder(Trip $trip, Order $order, ?CarbonImmutable $now = null): Trip
    {
        $now ??= CarbonImmutable::now();

        DB::transaction(function () use ($trip, $order, $now) {
            $order->forceFill(['trip_id' => $trip->id])->save();
            $this->replan($trip, $now);

            if ($trip->driver_id !== null) {
                $driver = Driver::withoutGlobalScopes()->findOrFail($trip->driver_id);
                $order->forceFill(['driver_id' => $driver->user_id])->save();
                if ($order->status === OrderStatus::Ready) {
                    $this->machine->transition($order, OrderStatus::DriverAssigned, Actor::system());
                }
            }

            if ($trip->status === TripStatus::Offering) {
                DriverOffer::query()->where('trip_id', $trip->id)->where('status', OfferStatus::Pending)
                    ->update(['earnings' => $trip->earnings]);
            }
        });

        if ($trip->driver_id !== null) {
            $this->updated($trip, TripUpdated::ORDER_ADDED);
        }

        return $trip;
    }

    /**
     * An order of an assigned trip became ready: hand it to the driver (and
     * mark the driver as at the branch when they already are).
     */
    public function orderReady(Order $order): void
    {
        if ($order->trip_id === null || $order->status !== OrderStatus::Ready) {
            return;
        }
        $trip = Trip::withoutGlobalScopes()->find($order->trip_id);
        if ($trip === null || $trip->driver_id === null || ! in_array($trip->status, [TripStatus::Assigned, TripStatus::AtBranch], true)) {
            return;
        }

        $driver = Driver::withoutGlobalScopes()->findOrFail($trip->driver_id);
        DB::transaction(function () use ($order, $trip, $driver) {
            if ($order->driver_id === null) {
                $order->forceFill(['driver_id' => $driver->user_id])->save();
            }
            $this->machine->transition($order, OrderStatus::DriverAssigned, Actor::system());
            if ($trip->status === TripStatus::AtBranch) {
                $this->machine->transition($order, OrderStatus::DriverAtBranch, Actor::system());
            }
        });

        $this->updated($trip, TripUpdated::ORDER_READY);
    }

    /**
     * An order cancelled before pickup leaves its trip. An empty trip is
     * cancelled: its open offer is withdrawn and its driver freed.
     */
    public function detachOrder(Order $order, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();
        if ($order->trip_id === null) {
            return;
        }

        $result = DB::transaction(function () use ($order, $now) {
            $trip = Trip::withoutGlobalScopes()->lockForUpdate()->find($order->trip_id);
            if ($trip === null || in_array($trip->status, [TripStatus::PickedUp, TripStatus::Completed, TripStatus::Cancelled], true)) {
                return null;
            }

            $order->forceFill(['trip_id' => null, 'trip_sequence' => null, 'driver_id' => null])->save();

            if (Order::withoutGlobalScopes()->where('trip_id', $trip->id)->exists()) {
                $this->replan($trip, $now);

                return [$trip, false];
            }

            $this->withdrawPendingOffer($trip, OfferWithdrawReason::Cancelled);
            $driver = $trip->driver_id === null ? null : Driver::withoutGlobalScopes()->find($trip->driver_id);
            $trip->forceFill(['status' => TripStatus::Cancelled, 'cancelled_at' => $now])->save();
            if ($driver !== null) {
                $this->release($driver);
                TripWithdrawn::dispatch($driver->user_id, $trip->id, WithdrawReason::Cancelled);
            }

            return [$trip, true];
        });

        if ($result !== null && ! $result[1] && $result[0]->driver_id !== null) {
            $this->updated($result[0], TripUpdated::ORDER_REMOVED);
        }
    }

    /**
     * Take the trip away from its driver and send it back to dispatch
     * (reassignment, or HQ's "re-dispatch"). A pending offer is cancelled.
     * A picked-up trip is never taken away.
     *
     * @throws DispatchError 409 for a trip that is picked up or finished
     */
    public function withdraw(Trip $trip, WithdrawReason $reason, ?CarbonImmutable $now = null): Trip
    {
        $now ??= CarbonImmutable::now();

        if ($trip->status->isUnassigned()) {
            return $this->cancelOffer($trip, $now);
        }
        if (! in_array($trip->status, [TripStatus::Assigned, TripStatus::AtBranch], true)) {
            throw DispatchError::status();
        }

        DB::transaction(function () use ($trip, $reason, $now) {
            $driver = Driver::withoutGlobalScopes()->findOrFail((int) $trip->driver_id);

            DriverOffer::query()->where('trip_id', $trip->id)->where('driver_id', $driver->id)
                ->where('status', OfferStatus::Accepted)
                ->update(['status' => OfferStatus::Withdrawn]);

            $trip->forceFill([
                'status' => TripStatus::Pending,
                'driver_id' => null,
                'assigned_at' => null,
                'assigned_by' => null,
                'arrived_branch_at' => null,
            ]);
            $alert = $reason->alertReason();
            if ($alert !== null) {
                $trip->forceFill(['alerted_at' => $now, 'alert_reason' => $alert]);
            }
            $trip->save();

            foreach ($this->orders($trip) as $order) {
                $order->forceFill(['driver_id' => null])->save();
                if (in_array($order->status, [OrderStatus::DriverAssigned, OrderStatus::DriverAtBranch], true)) {
                    $this->machine->transition($order, OrderStatus::Ready, Actor::system(), ['reason' => 'reassigned']);
                }
            }

            if ($reason === WithdrawReason::DriverOffline) {
                $this->shifts->forceOffline($driver, $now);
            } else {
                $this->release($driver);
            }

            TripWithdrawn::dispatch($driver->user_id, $trip->id, $reason);
            if ($alert !== null) {
                DispatchAlert::dispatch($trip->company_id, $trip->id, $trip->branch_id, $alert, $now);
            }
        });

        return $trip;
    }

    /**
     * HQ or the branch assigns the trip by hand: an accepted offer is
     * recorded for the driver directly, skipping the offer step. A driver
     * already collecting from the same branch (not picked up yet) takes
     * the trip's orders onto their current trip.
     *
     * @throws DispatchError 409 when the trip already has a driver or the driver can't take it now
     *                       (busy elsewhere, offline, or their phone isn't reporting)
     */
    public function assign(Trip $trip, Driver $driver, User $by, ?CarbonImmutable $now = null): Trip
    {
        $now ??= CarbonImmutable::now();

        $assigned = DB::transaction(function () use ($trip, $driver, $by, $now) {
            $locked = Trip::withoutGlobalScopes()->lockForUpdate()->findOrFail($trip->id);
            $lockedDriver = Driver::withoutGlobalScopes()->lockForUpdate()->findOrFail($driver->id);
            if (! $locked->status->isUnassigned() || $lockedDriver->company_id !== $locked->company_id) {
                throw DispatchError::status();
            }

            $current = null;
            if ($lockedDriver->status === DriverStatus::OnTrip) {
                $current = $lockedDriver->activeTrip();
                if ($current === null || $current->branch_id !== $locked->branch_id
                    || ! in_array($current->status, [TripStatus::Assigned, TripStatus::AtBranch], true)) {
                    throw DispatchError::status(__('driver.errors.busy_elsewhere'));
                }
            } elseif ($lockedDriver->status !== DriverStatus::Available || ! $lockedDriver->active) {
                throw DispatchError::status(__('driver.errors.not_available'));
            }
            // The sweep takes a trip back from a silent phone: don't hand it one.
            $branch = Branch::withoutGlobalScopes()->findOrFail($locked->branch_id);
            if (! DriverRoster::reporting($lockedDriver, DispatchSettings::for($branch)->reassignOfflineSeconds, $now)) {
                throw DispatchError::status(__('driver.errors.not_reporting'));
            }

            $this->withdrawPendingOffer($locked, OfferWithdrawReason::Taken);
            $km = $lockedDriver->hasLocation()
                ? Geo::distanceKm((float) $lockedDriver->last_lat, (float) $lockedDriver->last_lng, $branch->lat, $branch->lng)
                : 0.0;

            DriverOffer::query()->create([
                'trip_id' => $locked->id,
                'driver_id' => $lockedDriver->id,
                'status' => OfferStatus::Accepted,
                'score' => 0,
                'eta_to_branch_s' => Geo::etaSeconds($km),
                'earnings' => $locked->earnings,
                'expires_at' => $now,
                'responded_at' => $now,
            ]);

            if ($current !== null) {
                $merged = $this->merge($locked, $current, $lockedDriver, $now, Actor::staff($by), TripUpdated::ORDER_ADDED);
                // Staff chose this driver for the order: the trip is theirs now.
                $merged->forceFill(['assigned_by' => $by->id])->save();

                return $merged;
            }

            return $this->assignTo($locked, $lockedDriver, $now, Actor::staff($by), TripUpdated::ASSIGNED, $by);
        });

        $trip->setRawAttributes($assigned->getAttributes(), true);
        $driver->refresh();

        return $assigned;
    }

    /**
     * The branch hands one delivery order to a driver by hand. An order the
     * dispatcher hasn't planned yet gets its own trip first; an order on a
     * trip still looking for a driver takes that whole trip with it.
     *
     * @throws DispatchError 409 when the order can't take a driver now, or the driver can't take it
     */
    public function assignOrder(Order $order, Driver $driver, User $by, ?CarbonImmutable $now = null): Trip
    {
        $now ??= CarbonImmutable::now();

        $trip = DB::transaction(function () use ($order, $now) {
            $locked = Order::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);
            if ($locked->type !== OrderType::Delivery || $locked->driver_id !== null
                || ! in_array($locked->status, [OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Ready], true)) {
                throw DispatchError::status(__('driver.errors.not_assignable'));
            }
            if ($locked->trip_id !== null) {
                return Trip::withoutGlobalScopes()->findOrFail($locked->trip_id);
            }

            $branch = Branch::withoutGlobalScopes()->findOrFail($locked->branch_id);
            $trip = Trip::withoutGlobalScopes()->create([
                'company_id' => $branch->company_id,
                'branch_id' => $branch->id,
                'status' => TripStatus::Pending,
                'dispatch_at' => $now,
                'search_radius_km' => DispatchSettings::for($branch)->searchRadiusKm,
            ])->refresh();

            return $this->addOrder($trip, $locked, $now);
        });

        $assigned = $this->assign($trip, $driver, $by, $now);
        $order->refresh();

        return $assigned;
    }

    /**
     * Withdraw the trip's open offer and send it back to dispatch (no miss
     * counted; that driver isn't offered this trip again).
     */
    public function cancelOffer(Trip $trip, ?CarbonImmutable $now = null): Trip
    {
        DB::transaction(function () use ($trip) {
            $this->withdrawPendingOffer($trip, OfferWithdrawReason::Cancelled);
            if ($trip->status === TripStatus::Offering) {
                $trip->forceFill(['status' => TripStatus::Pending])->save();
            }
        });

        return $trip;
    }

    /**
     * Re-plan the trip: stop order, planned distance and pay estimate.
     */
    public function replan(Trip $trip, CarbonImmutable $now): void
    {
        $branch = Branch::withoutGlobalScopes()->findOrFail($trip->branch_id);
        $orders = Order::withoutGlobalScopes()->where('trip_id', $trip->id)->get();
        $route = $this->batcher->sequence($branch, $orders);

        foreach ($route as $i => $order) {
            if ($order->trip_sequence !== $i + 1) {
                $order->forceFill(['trip_sequence' => $i + 1])->save();
            }
        }

        $km = round(Geo::roadKm($this->batcher->routeStraightKm($branch, $route)), 2);
        $trip->forceFill([
            'distance_km' => $km,
            'earnings' => $this->earnings->total($branch, count($route), $km, $trip->assigned_at ?? $now),
        ])->save();
    }

    /**
     * The orders of a trip, in stop order.
     *
     * @return list<Order>
     */
    public function orders(Trip $trip): array
    {
        return array_values(Order::withoutGlobalScopes()
            ->where('trip_id', $trip->id)
            ->orderBy('trip_sequence')
            ->orderBy('id')
            ->get()
            ->all());
    }

    /** @param  User|null  $by  staff who picked the driver by hand; null when the driver took an offer */
    private function assignTo(Trip $trip, Driver $driver, CarbonImmutable $now, Actor $actor, ?string $notify, ?User $by = null): Trip
    {
        $trip->forceFill([
            'driver_id' => $driver->id,
            'status' => TripStatus::Assigned,
            'assigned_at' => $now,
            'assigned_by' => $by?->id,
            'alerted_at' => null,
            'alert_reason' => null,
        ])->save();
        $this->replan($trip, $now);

        $driver->forceFill(['status' => DriverStatus::OnTrip])->save();

        foreach ($this->orders($trip) as $order) {
            $order->forceFill(['driver_id' => $driver->user_id])->save();
            if ($order->status === OrderStatus::Ready) {
                $this->machine->transition($order, OrderStatus::DriverAssigned, $actor);
            }
        }

        $this->updated($trip, $notify, $driver);

        return $trip;
    }

    /**
     * The driver was offered a second trip from the branch they're already
     * collecting from: its orders join their current trip.
     */
    private function merge(Trip $offered, Trip $current, Driver $driver, CarbonImmutable $now, ?Actor $actor = null, ?string $notify = null): Trip
    {
        $actor ??= $this->driverActor($driver);

        foreach ($this->orders($offered) as $order) {
            $order->forceFill(['trip_id' => $current->id, 'driver_id' => $driver->user_id])->save();
            if ($order->status === OrderStatus::Ready) {
                $this->machine->transition($order, OrderStatus::DriverAssigned, $actor);
            }
            if ($current->status === TripStatus::AtBranch && $order->status === OrderStatus::DriverAssigned) {
                $this->machine->transition($order, OrderStatus::DriverAtBranch, $actor);
            }
        }

        $offered->forceFill(['status' => TripStatus::Cancelled, 'cancelled_at' => $now, 'alerted_at' => null, 'alert_reason' => null])->save();
        $this->replan($current, $now);
        $this->updated($current, $notify, $driver);

        return $current;
    }

    /**
     * A manager says [$order] has left: its driver took every order of the
     * trip along.
     *
     * @throws TransitionDenied when another order of the trip is still in the kitchen
     */
    private function leaveTogether(Trip $trip, Order $order, Actor $actor, CarbonImmutable $now): void
    {
        foreach ($this->orders($trip) as $other) {
            if ($other->id === $order->id || $other->status->isFinal()) {
                continue;
            }
            if ($other->status->isBefore(OrderStatus::Ready)) {
                throw new TransitionDenied($order->status, OrderStatus::OnTheWay, __('orders.errors.trip_not_ready', ['code' => $other->code]));
            }
            $this->machine->set($other, OrderStatus::OnTheWay, $actor);
        }

        $trip->forceFill([
            'status' => TripStatus::PickedUp,
            'arrived_branch_at' => $trip->arrived_branch_at ?? $now,
            'picked_up_at' => $now,
        ])->save();
    }

    private function completeIfDone(Trip $trip, Driver $driver, CarbonImmutable $now): void
    {
        $orders = $this->orders($trip);
        foreach ($orders as $order) {
            if (! $order->status->isFinal()) {
                return;
            }
        }

        $branch = Branch::withoutGlobalScopes()->findOrFail($trip->branch_id);
        $km = (float) $trip->distance_km;
        $parts = $this->earnings->breakdown($branch, count($orders), $km, $trip->assigned_at ?? $now);
        $driver = Driver::withoutGlobalScopes()->lockForUpdate()->findOrFail($driver->id);

        foreach ($parts as $type => $amount) {
            DriverEarning::withoutGlobalScopes()->create([
                'driver_id' => $driver->id,
                'company_id' => $driver->company_id,
                'shift_id' => $driver->current_shift_id,
                'trip_id' => $trip->id,
                'type' => $type,
                'amount' => $amount,
                'earned_at' => $now,
            ]);
        }
        $total = array_sum($parts);

        $trip->forceFill(['status' => TripStatus::Completed, 'completed_at' => $now, 'earnings' => $total])->save();
        $this->shifts->recordTrip($driver, count($orders), $km, $total);

        $driver->forceFill(['last_order_at' => $now])->save();
        $this->release($driver);
    }

    /** Back to available unless the driver still has another active trip. */
    private function release(Driver $driver): void
    {
        if ($driver->status === DriverStatus::OnTrip && $driver->activeTrip() === null) {
            $driver->forceFill(['status' => DriverStatus::Available])->save();
        }
    }

    private function withdrawPendingOffer(Trip $trip, OfferWithdrawReason $reason): void
    {
        $offer = $trip->pendingOffer();
        if ($offer === null) {
            return;
        }

        $offer->forceFill(['status' => OfferStatus::Withdrawn])->save();
        $userId = (int) Driver::withoutGlobalScopes()->whereKey($offer->driver_id)->value('user_id');
        OfferWithdrawn::dispatch($userId, $offer->id, $reason);
    }

    /**
     * @throws DispatchError 422 errors.otp, 429 when locked
     */
    private function checkOtp(Order $order, string $otp): void
    {
        $max = max(1, (int) config('platform.dispatch.otp_max_attempts', 5));
        $lockMinutes = max(1, (int) config('platform.dispatch.otp_lock_minutes', 10));
        $attemptsKey = 'dispatch:otp:attempts:'.$order->id;
        $lockKey = 'dispatch:otp:locked:'.$order->id;

        if ($this->cache->has($lockKey)) {
            throw DispatchError::otpLocked($lockMinutes);
        }

        if ($order->delivery_otp !== null && hash_equals($order->delivery_otp, trim($otp))) {
            $this->cache->forget($attemptsKey);

            return;
        }

        $attempts = (int) $this->cache->get($attemptsKey, 0) + 1;
        if ($attempts >= $max) {
            $this->cache->forget($attemptsKey);
            $this->cache->put($lockKey, true, now()->addMinutes($lockMinutes));
            throw DispatchError::otpLocked($lockMinutes);
        }

        $this->cache->put($attemptsKey, $attempts, now()->addMinutes($lockMinutes));
        throw DispatchError::otp($max - $attempts);
    }

    private function assertOwns(Driver $driver, Trip $trip): void
    {
        if ($trip->driver_id !== $driver->id) {
            throw (new ModelNotFoundException)->setModel(Trip::class, [$trip->id]);
        }
    }

    private function tripOf(Driver $driver, Order $order): Trip
    {
        $trip = $order->trip_id === null ? null : Trip::withoutGlobalScopes()->find($order->trip_id);
        if ($trip === null || $trip->driver_id !== $driver->id) {
            throw (new ModelNotFoundException)->setModel(Order::class, [$order->code]);
        }

        return $trip;
    }

    private function driverActor(Driver $driver): Actor
    {
        $driver->loadMissing('user');

        return Actor::driver($driver->user);
    }

    /** Re-read the trip, broadcast it to its driver, return it. */
    private function updated(Trip $trip, ?string $notify, ?Driver $driver = null): Trip
    {
        $trip->refresh();
        if ($trip->driver_id !== null) {
            $userId = $driver?->id === $trip->driver_id
                ? $driver->user_id
                : (int) Driver::withoutGlobalScopes()->whereKey($trip->driver_id)->value('user_id');
            TripUpdated::dispatch($userId, $trip->id, TripPresenter::present($trip), $notify);
        }

        return $trip;
    }
}
