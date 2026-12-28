<?php

namespace App\Domain\Orders;

use App\Domain\Analytics\PrepTime\PrepEstimate;
use App\Domain\Branches\Models\Branch;
use App\Domain\Marketing\Coupons;
use App\Domain\Orders\DriveThru\KitchenStarts;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Events\OrderAcceptanceEscalated;
use App\Domain\Orders\Events\OrderRerouted;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use App\Domain\Orders\Payments\Payments;
use App\Domain\Orders\Support\Actor;
use App\Domain\Orders\Support\PrepTimePredictor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The only way an order's status changes.
 *
 * Each change runs in a transaction on a locked row, is checked against the
 * lifecycle (OrderStatus::next) and the order type, stamps the matching
 * timestamps, settles or releases payment, writes an order_events row and
 * fires OrderStatusChanged once the transaction commits.
 */
final class OrderStateMachine
{
    public function __construct(
        private readonly PrepTimePredictor $prep,
        private readonly Payments $payments,
        private readonly Coupons $coupons,
    ) {}

    /**
     * @param  array<string, mixed>  $meta  e.g. ['reason' => 'out_of_stock'], ['prep_minutes' => 25] on accept
     *
     * @throws TransitionDenied
     */
    public function transition(Order $order, OrderStatus $to, Actor $actor, array $meta = []): Order
    {
        return DB::transaction(function () use ($order, $to, $actor, $meta) {
            $locked = $this->lock($order);
            $from = $locked->status;

            $this->guard($locked, $from, $to);
            $this->apply($locked, $to, $meta);
            $locked->save();

            $this->record($locked, 'status', $from, $to, $actor, $meta);
            OrderStatusChanged::dispatch($locked, $from, $to, $actor);

            $order->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }

    /**
     * A manager sets the status by hand, past steps nobody pressed or back
     * after a wrong press. The skipped steps leave their times on the order,
     * but it is one change: one event, one message to the customer.
     *
     * @param  array<string, mixed>  $meta  as for transition()
     *
     * @throws TransitionDenied
     */
    public function set(Order $order, OrderStatus $to, Actor $actor, array $meta = []): Order
    {
        return DB::transaction(function () use ($order, $to, $actor, $meta) {
            $locked = $this->lock($order);
            $from = $locked->status;
            if (! in_array($to, $from->settable($locked->isDelivery()), true)) {
                throw TransitionDenied::between($from, $to);
            }

            $to->isBefore($from) ? $this->stepBack($locked, $to) : $this->stepOn($locked, $to, $meta);
            $locked->save();

            $this->record($locked, 'status', $from, $to, $actor, [...$meta, 'manual' => true]);
            OrderStatusChanged::dispatch($locked, $from, $to, $actor);

            $order->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }

    public function canTransition(Order $order, OrderStatus $to): bool
    {
        try {
            $this->guard($order, $order->status, $to);

            return true;
        } catch (TransitionDenied) {
            return false;
        }
    }

    /**
     * Hand a still-unaccepted order to a sister branch. The status stays
     * pending_acceptance; the acceptance clock restarts.
     */
    public function reroute(Order $order, Branch $to, int $prepMinutes, int $etaMinutes, Actor $actor): Order
    {
        return DB::transaction(function () use ($order, $to, $prepMinutes, $etaMinutes, $actor) {
            $locked = $this->lock($order);
            if ($locked->status !== OrderStatus::PendingAcceptance) {
                throw TransitionDenied::between($locked->status, OrderStatus::PendingAcceptance);
            }

            $fromBranchId = $locked->branch_id;
            $now = CarbonImmutable::now();
            $locked->forceFill([
                'branch_id' => $to->id,
                'pending_since' => $now,
                'escalation_level' => 0,
                'reroute_count' => $locked->reroute_count + 1,
                'predicted_prep_min' => $prepMinutes,
                'quoted_eta_min' => $etaMinutes,
                'promised_at' => $now->addMinutes($etaMinutes),
            ])->save();

            $this->record($locked, 'rerouted', OrderStatus::PendingAcceptance, OrderStatus::PendingAcceptance, $actor, [
                'from_branch_id' => $fromBranchId,
                'to_branch_id' => $to->id,
            ]);
            OrderRerouted::dispatch($locked, $fromBranchId);

            $order->setRawAttributes($locked->getAttributes(), true);

            return $locked;
        });
    }

    /** Record an acceptance escalation and ring the right people. */
    public function escalate(Order $order, int $level, int $waitingSeconds): void
    {
        DB::transaction(function () use ($order, $level, $waitingSeconds) {
            $locked = $this->lock($order);
            if ($locked->status !== OrderStatus::PendingAcceptance || $locked->escalation_level >= $level) {
                return;
            }

            $locked->forceFill(['escalation_level' => $level])->save();
            $this->record($locked, 'escalated', $locked->status, $locked->status, Actor::system(), [
                'level' => $level,
                'waiting_seconds' => $waitingSeconds,
            ]);
            OrderAcceptanceEscalated::dispatch($locked, $level, $waitingSeconds);

            $order->setRawAttributes($locked->getAttributes(), true);
        });
    }

    private function lock(Order $order): Order
    {
        return Order::withoutGlobalScopes()->lockForUpdate()->findOrFail($order->id);
    }

    private function guard(Order $order, OrderStatus $from, OrderStatus $to): void
    {
        if (! $from->canMoveTo($to)) {
            throw TransitionDenied::between($from, $to);
        }

        if ($to->isDeliveryOnly() && ! $order->isDelivery()) {
            throw new TransitionDenied($from, $to, __('orders.errors.delivery_only', ['to' => $to->label()]));
        }

        if ($from === OrderStatus::Ready && $to === OrderStatus::Delivered && $order->isDelivery()) {
            throw new TransitionDenied($from, $to, __('orders.errors.pickup_only'));
        }

        if ($to === OrderStatus::Refunded && $order->payment_status !== PaymentStatus::Paid) {
            throw new TransitionDenied($from, $to, __('orders.errors.not_paid'));
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function apply(Order $order, OrderStatus $to, array $meta): void
    {
        $now = CarbonImmutable::now();
        $order->status = $to;

        switch ($to) {
            case OrderStatus::PendingAcceptance:
                $order->pending_since = $now;
                break;

            case OrderStatus::Accepted:
                // The kitchen's own estimate wins; otherwise re-predict with the
                // kitchen as it is now, not as it was at checkout.
                $estimate = isset($meta['prep_minutes']) && (int) $meta['prep_minutes'] > 0
                    ? new PrepEstimate((int) $meta['prep_minutes'], PrepEstimate::KITCHEN)
                    : $this->prep->estimate(Branch::withoutGlobalScopes()->findOrFail($order->branch_id), $this->prepLines($order));
                $prep = $estimate->minutes;
                $travel = (int) max(0, $order->quoted_eta_min - $order->predicted_prep_min);
                $order->predicted_prep_min = $prep;
                $order->prep_model = $estimate->model;
                $order->accepted_at = $now;
                $order->ready_at = $now->addMinutes($prep);
                $order->promised_at = $now->addMinutes($prep + $travel);
                // Held for a drive-thru customer: the clock starts when they set off.
                if ($order->isHeldForCustomer()) {
                    $order->ready_at = null;
                }
                // A pickup time: ready then; the kitchen starts prep minutes before.
                KitchenStarts::plan($order, $prep, $now);
                break;

            case OrderStatus::Ready:
                $order->ready_actual_at = $now;
                $order->actual_prep_min = $order->accepted_at === null ? null
                    : (int) max(0, round($order->accepted_at->diffInSeconds($now) / 60));
                break;

            case OrderStatus::Delivered:
                $order->delivered_at = $now;
                $this->payments->settle($order);
                break;

            case OrderStatus::Rejected:
            case OrderStatus::CancelledByCustomer:
            case OrderStatus::CancelledByBranch:
            case OrderStatus::FailedDelivery:
                $order->cancelled_at = $now;
                $order->cancel_reason = isset($meta['reason']) ? (string) $meta['reason'] : $order->cancel_reason;
                $this->payments->release($order);
                if ($to->isCancellation()) {
                    $this->coupons->release($order);
                }
                break;

            case OrderStatus::Refunded:
                $this->payments->refund($order);
                break;

            default:
                break;
        }
    }

    /**
     * Forward by hand, with the times of the steps nobody pressed. Nobody saw
     * the kitchen's real prep time, so none is recorded or learned from.
     *
     * @param  array<string, mixed>  $meta
     */
    private function stepOn(Order $order, OrderStatus $to, array $meta): void
    {
        $now = CarbonImmutable::now();
        $neverAccepted = $order->accepted_at === null;

        if ($neverAccepted && $to !== OrderStatus::Accepted && ! $to->isCancellation()) {
            $this->apply($order, OrderStatus::Accepted, $meta);
        }
        if ($to->hasLeftBranch() && $order->ready_actual_at === null) {
            $order->ready_actual_at = $order->ready_at !== null && $order->ready_at->lessThan($now) ? $order->ready_at : $now;
        }

        $this->apply($order, $to, $meta);

        if ($neverAccepted && $to === OrderStatus::Ready) {
            $order->actual_prep_min = null;
        }
        if ($to === OrderStatus::Arrived) {
            $order->arrived_at = $now;
        }
    }

    /** Back by hand: what the later steps recorded is no longer true. */
    private function stepBack(Order $order, OrderStatus $to): void
    {
        $order->status = $to;
        $order->arrived_at = null;
        if (! $to->hasLeftBranch() && $to->isBefore(OrderStatus::Ready)) {
            $order->ready_actual_at = null;
            $order->actual_prep_min = null;
        }
    }

    /**
     * @return list<array{minutes: int, quantity: int}>
     */
    private function prepLines(Order $order): array
    {
        return array_values($order->items()->get(['prep_minutes', 'quantity'])
            ->map(fn ($item) => ['minutes' => (int) $item->prep_minutes, 'quantity' => (int) $item->quantity])
            ->all());
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function record(Order $order, string $type, ?OrderStatus $from, OrderStatus $to, Actor $actor, array $meta): void
    {
        OrderEvent::query()->create([
            'order_id' => $order->id,
            'type' => $type,
            'from_status' => $from?->value,
            'to_status' => $to->value,
            'actor_type' => $actor->type,
            'actor_id' => $actor->id,
            'meta' => $meta === [] ? null : $meta,
            'created_at' => CarbonImmutable::now(),
        ]);
    }
}
