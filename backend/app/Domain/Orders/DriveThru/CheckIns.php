<?php

namespace App\Domain\Orders\DriveThru;

use App\Domain\Branches\Models\Branch;
use App\Domain\Dispatch\Geo;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Events\CustomerCheckedIn;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The drive-thru customer's signals: "I'm on my way" and "I'm here" (with
 * the lane they pulled into), each recorded once (saying "I'm here" again
 * only moves the lane), and, when they choose to share it, their location
 * while they drive over. Only the distance to the branch is kept.
 *
 * An order the kitchen holds until the customer sets off ("start when I set
 * off") is released by the first of these: its ready time starts then, and
 * the board is told to start it. An order for a pickup time starts when
 * its kitchen start comes (KitchenStarts), or when the car arrives first.
 */
final class CheckIns
{
    /** Location pings closer together than this are ignored. */
    public const PING_SECONDS = 10;

    /** The board hears that a car moved at most this often. */
    public const BOARD_SECONDS = 45;

    /** A distance older than this is no longer shown. */
    public const FRESH_SECONDS = 180;

    public function onTheWay(Order $order): Order
    {
        return $this->record($order, function (Order $locked): bool {
            if ($locked->customer_on_way_at !== null || $locked->customer_arrived_at !== null) {
                return false;
            }
            $locked->customer_on_way_at = CarbonImmutable::now();

            return true;
        }, CustomerCheckedIn::ON_THE_WAY);
    }

    public function arrived(Order $order, ?int $lane): Order
    {
        self::ensureDriveThru($order);
        $branch = Branch::withoutGlobalScopes()->findOrFail($order->branch_id);
        $lanes = count($branch->laneNames());
        if ($lane !== null && ($lane < 1 || $lane > max(1, $lanes))) {
            throw ValidationException::withMessages(['lane' => __('orders.drive_thru.no_such_lane')]);
        }
        if ($lane === null && $lanes > 1) {
            throw ValidationException::withMessages(['lane' => __('orders.drive_thru.pick_lane')]);
        }

        return $this->record($order, function (Order $locked) use ($lane, $lanes): bool {
            $newLane = $lane ?? ($lanes === 1 ? 1 : null);
            if ($locked->customer_arrived_at !== null && $locked->lane === $newLane) {
                return false;
            }
            $locked->customer_arrived_at ??= CarbonImmutable::now();
            $locked->lane = $newLane;

            return true;
        }, CustomerCheckedIn::ARRIVED);
    }

    /**
     * A shared location. Inside the branch's approach distance the kitchen
     * is told the car is close (once); inside its arrival distance the
     * customer is checked in (in the only lane, or none yet when the branch
     * has several: the app then asks which). Otherwise the board hears the
     * new distance now and then.
     */
    public function located(Order $order, float $lat, float $lng): Order
    {
        self::ensureDriveThru($order);
        $branch = Branch::withoutGlobalScopes()->findOrFail($order->branch_id);
        $metres = (int) round(Geo::distanceKm($lat, $lng, (float) $branch->lat, (float) $branch->lng) * 1000);
        $now = CarbonImmutable::now();

        return DB::transaction(function () use ($order, $branch, $metres, $now): Order {
            $locked = Order::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status->isFinal()) {
                throw new ConflictHttpException(__('orders.drive_thru.order_closed'));
            }
            if ($locked->customer_located_at?->greaterThan($now->subSeconds(self::PING_SECONDS))) {
                return $locked;
            }

            $held = $locked->isHeldForCustomer();
            $scheduled = $locked->isWaitingForPickupTime();
            $before = $locked->customer_distance_m;
            $locked->customer_distance_m = $metres;
            $locked->customer_located_at = $now;
            $kind = null;

            if ($locked->customer_arrived_at === null && $metres <= $branch->drive_thru_arrival_m) {
                $locked->customer_arrived_at = $now;
                $locked->lane ??= count($branch->laneNames()) === 1 ? 1 : null;
                $kind = CustomerCheckedIn::ARRIVED;
            } elseif ($locked->customer_arrived_at === null && $metres <= $branch->drive_thru_approach_m
                && ($before === null || $before > $branch->drive_thru_approach_m)) {
                $locked->customer_on_way_at ??= $now;
                $kind = CustomerCheckedIn::CLOSE;
            } elseif ($held) {
                // Sharing their location means they are driving over.
                $locked->customer_on_way_at = $now;
                $kind = CustomerCheckedIn::ON_THE_WAY;
            } elseif ($locked->customer_arrived_at === null
                && Cache::add('drive-thru:located:'.$locked->id, true, self::BOARD_SECONDS)) {
                $kind = CustomerCheckedIn::LOCATED;
            }

            $released = $held && $this->release($locked, $now);
            if ($scheduled && $kind === CustomerCheckedIn::ARRIVED) {
                $released = KitchenStarts::startForArrival($locked, $now) || $released;
            }
            $locked->save();
            if ($kind !== null) {
                CustomerCheckedIn::dispatch($locked, $kind, $released);
            }

            return $locked;
        });
    }

    /**
     * A held order's customer set off: its ready time starts now. Returns
     * whether the order is released.
     */
    private function release(Order $order, CarbonImmutable $now): bool
    {
        if ($order->isHeldForCustomer()) {
            return false;
        }
        if ($order->accepted_at !== null && $order->ready_at === null) {
            $order->ready_at = $now->addMinutes(max(1, $order->predicted_prep_min));
            $order->promised_at = $order->ready_at;
        }

        return true;
    }

    private static function ensureDriveThru(Order $order): void
    {
        if ($order->type !== OrderType::DriveThru) {
            throw new ConflictHttpException(__('orders.drive_thru.not_drive_thru'));
        }
    }

    /** @param  callable(Order): bool  $change */
    private function record(Order $order, callable $change, string $kind): Order
    {
        self::ensureDriveThru($order);

        return DB::transaction(function () use ($order, $change, $kind): Order {
            $locked = Order::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status->isFinal()) {
                throw new ConflictHttpException(__('orders.drive_thru.order_closed'));
            }
            $held = $locked->isHeldForCustomer();
            $scheduled = $locked->isWaitingForPickupTime();
            if ($change($locked)) {
                $now = CarbonImmutable::now();
                $released = $held && $this->release($locked, $now);
                // A car here before its pickup time's kitchen start: start it now.
                if ($scheduled && $kind === CustomerCheckedIn::ARRIVED) {
                    $released = KitchenStarts::startForArrival($locked, $now) || $released;
                }
                $locked->save();
                CustomerCheckedIn::dispatch($locked, $kind, $released);
            }

            return $locked;
        });
    }
}
