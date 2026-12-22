<?php

namespace App\Domain\Orders\Events;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Support\Actor;
use App\Domain\Shared\Queue\BroadcastRetry;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\SerializesModels;

/**
 * Fired for every status change, after the transaction commits.
 * Listeners: overload re-check now; push/WhatsApp (Phase 6), dispatch
 * (Phase 4) and analytics hang off this same event.
 */
#[Tries(BroadcastRetry::TRIES)]
#[Backoff(BroadcastRetry::BACKOFF)]
class OrderStatusChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public Order $order,
        public ?OrderStatus $from,
        public OrderStatus $to,
        public Actor $actor,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel('branch.'.$this->order->branch_id),
            new PrivateChannel('order.'.$this->order->id),
        ];

        if ($this->order->driver_id !== null) {
            $channels[] = new PrivateChannel('driver.'.$this->order->driver_id);
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'order.status_changed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->order->id,
            'code' => $this->order->code,
            'branch_id' => $this->order->branch_id,
            'type' => $this->order->type->value,
            'from' => $this->from?->value,
            'status' => $this->to->value,
            'total' => $this->order->total,
            'ready_at' => $this->order->ready_at?->toIso8601String(),
            'promised_at' => $this->order->promised_at?->toIso8601String(),
            'at' => $this->order->updated_at->toIso8601String(),
        ];
    }
}
