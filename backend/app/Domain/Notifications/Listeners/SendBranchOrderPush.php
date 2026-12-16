<?php

namespace App\Domain\Notifications\Listeners;

use App\Domain\Notifications\BranchOrderPush;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderAcceptanceEscalated;
use App\Domain\Orders\Events\OrderRerouted;
use App\Domain\Orders\Events\OrderStatusChanged;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Wakes the restaurant tablet: a new order (or one rerouted here), an
 * escalation, or a cancellation that stops the alarm. Queued, so checkout
 * never waits on FCM.
 */
final class SendBranchOrderPush implements ShouldQueue
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 15];

    public function __construct(private readonly BranchOrderPush $push) {}

    public function shouldQueue(OrderStatusChanged|OrderAcceptanceEscalated|OrderRerouted $event): bool
    {
        if ($event instanceof OrderStatusChanged) {
            return $event->to === OrderStatus::PendingAcceptance || $event->to->isCancellation();
        }

        if ($event instanceof OrderAcceptanceEscalated) {
            return in_array($event->level, [OrderAcceptanceEscalated::REALARM, OrderAcceptanceEscalated::MANAGER], true);
        }

        return true;
    }

    public function handle(OrderStatusChanged|OrderAcceptanceEscalated|OrderRerouted $event): void
    {
        $order = $event->order;

        match (true) {
            $event instanceof OrderStatusChanged => $this->push->send(
                $order,
                $order->branch_id,
                $event->to === OrderStatus::PendingAcceptance ? BranchOrderPush::NEW : BranchOrderPush::CANCELLED,
            ),
            $event instanceof OrderAcceptanceEscalated => $this->push->send($order, $order->branch_id, BranchOrderPush::ESCALATED, $event->level),
            default => $this->rerouted($event),
        };
    }

    /** The old branch's alarm stops; the new branch rings. */
    private function rerouted(OrderRerouted $event): void
    {
        $this->push->send($event->order, $event->fromBranchId, BranchOrderPush::CANCELLED);
        $this->push->send($event->order, $event->order->branch_id, BranchOrderPush::NEW);
    }
}
