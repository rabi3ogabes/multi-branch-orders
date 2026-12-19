<?php

namespace App\Domain\Orders\DriveThru;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\CustomerCheckedIn;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Pickup-time drive-thru orders whose kitchen start has come: the board is
 * told to start them (order.customer_checked_in, kind "start", released),
 * which also rings the tablet. Runs every minute (orders:start-scheduled);
 * each order is started once.
 */
final class KitchenStarts
{
    /** @return int orders started */
    public function sweep(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $started = 0;

        $due = Order::withoutGlobalScopes()
            ->where('status', OrderStatus::Accepted->value)
            ->whereNotNull('pickup_at')
            ->whereNull('kitchen_started_at')
            ->whereNull('customer_arrived_at')
            ->where('kitchen_start_at', '<=', $now)
            ->orderBy('kitchen_start_at')
            ->limit(200)
            ->get(['id']);

        foreach ($due as $row) {
            DB::transaction(function () use ($row, $now, &$started): void {
                $order = Order::withoutGlobalScopes()->lockForUpdate()->find($row->id);
                if ($order === null || ! $order->isWaitingForPickupTime()) {
                    return;
                }
                $order->kitchen_started_at = $now;
                $order->save();
                CustomerCheckedIn::dispatch($order, CustomerCheckedIn::START, true);
                $started++;
            });
        }

        return $started;
    }

    /**
     * A pickup-time order was accepted: plan its kitchen start from the prep
     * time; when that is already due (a near pickup time), it starts now.
     */
    public static function plan(Order $order, int $prepMinutes, CarbonImmutable $now): void
    {
        if (! $order->isWaitingForPickupTime() || $order->pickup_at === null) {
            return;
        }
        $start = $order->pickup_at->subMinutes(max(1, $prepMinutes));
        $order->kitchen_start_at = $start;
        $order->ready_at = $order->pickup_at;
        $order->promised_at = $order->pickup_at;
        if ($start->lessThanOrEqualTo($now)) {
            $order->kitchen_started_at = $now;
            $ready = $now->addMinutes(max(1, $prepMinutes));
            if ($ready->greaterThan($order->pickup_at)) {
                $order->ready_at = $ready;
                $order->promised_at = $ready;
            }
        }
    }

    /**
     * The car arrived before the kitchen started its pickup-time order:
     * start it now. Returns whether it was waiting.
     */
    public static function startForArrival(Order $order, CarbonImmutable $now): bool
    {
        if ($order->pickup_at === null || $order->kitchen_started_at !== null) {
            return false;
        }
        $order->kitchen_started_at = $now;
        if ($order->accepted_at !== null) {
            $order->kitchen_start_at = $now;
            $order->ready_at = $now->addMinutes(max(1, $order->predicted_prep_min));
            $order->promised_at = $order->ready_at;
        }

        return true;
    }
}
