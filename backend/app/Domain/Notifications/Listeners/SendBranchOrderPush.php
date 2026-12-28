<?php

namespace App\Domain\Notifications\Listeners;

use App\Domain\Notifications\BranchOrderPush;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\CustomerCheckedIn;
use App\Domain\Orders\Events\OrderAcceptanceEscalated;
use App\Domain\Orders\Events\OrderRerouted;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Shared\Queue\DeliveryGuard;
use App\Domain\Shared\Queue\ReliableQueueWork;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Wakes the restaurant tablet: a new order (or one rerouted here, or one
 * accepted automatically), an escalation or a drive-thru car at the window.
 * Once a waiting order is answered or cancelled, every device of the branch
 * is told to stop ringing. Queued, so checkout never waits on FCM.
 */
final class SendBranchOrderPush implements ShouldQueue
{
    use InteractsWithQueue;
    use ReliableQueueWork;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 15];

    public function __construct(private readonly BranchOrderPush $push) {}

    public function shouldQueue(OrderStatusChanged|OrderAcceptanceEscalated|OrderRerouted|CustomerCheckedIn $event): bool
    {
        if ($event instanceof CustomerCheckedIn) {
            return $event->kind === CustomerCheckedIn::ARRIVED || $event->released;
        }

        if ($event instanceof OrderStatusChanged) {
            return $event->to === OrderStatus::PendingAcceptance
                || $event->from === OrderStatus::PendingAcceptance
                || $event->to->isCancellation()
                || $this->autoAccepted($event);
        }

        if ($event instanceof OrderAcceptanceEscalated) {
            return in_array($event->level, [OrderAcceptanceEscalated::REALARM, OrderAcceptanceEscalated::MANAGER], true);
        }

        return true;
    }

    public function handle(OrderStatusChanged|OrderAcceptanceEscalated|OrderRerouted|CustomerCheckedIn $event): void
    {
        // Each push of this job goes out once, even when the job is retried.
        $this->deliverOnce(fn () => $this->dispatchPushes($event));
    }

    private function dispatchPushes(OrderStatusChanged|OrderAcceptanceEscalated|OrderRerouted|CustomerCheckedIn $event): void
    {
        $order = $event->order;

        match (true) {
            $event instanceof OrderStatusChanged => $this->push->send(
                $order,
                $order->branch_id,
                match (true) {
                    $event->to === OrderStatus::PendingAcceptance => BranchOrderPush::NEW,
                    $this->autoAccepted($event) => BranchOrderPush::AUTO_ACCEPTED,
                    // Also when it was accepted: the other devices stop ringing.
                    default => BranchOrderPush::CANCELLED,
                },
            ),
            $event instanceof OrderAcceptanceEscalated => $this->push->send($order, $order->branch_id, BranchOrderPush::ESCALATED, $event->level),
            $event instanceof CustomerCheckedIn => $this->push->send($order, $order->branch_id,
                $event->kind === CustomerCheckedIn::ARRIVED ? BranchOrderPush::ARRIVED : BranchOrderPush::START),
            default => $this->rerouted($event),
        };
    }

    /** Straight from checkout to the kitchen: nobody had to accept it. */
    private function autoAccepted(OrderStatusChanged $event): bool
    {
        return $event->from === OrderStatus::Placed && $event->to === OrderStatus::Accepted;
    }

    /** The old branch's alarm stops; the new branch rings. */
    private function rerouted(OrderRerouted $event): void
    {
        $guard = app(DeliveryGuard::class);
        $guard->once('cancelled:'.$event->fromBranchId, fn () => $this->push->send($event->order, $event->fromBranchId, BranchOrderPush::CANCELLED));
        $guard->once('new:'.$event->order->branch_id, fn () => $this->push->send($event->order, $event->order->branch_id, BranchOrderPush::NEW));
    }
}
