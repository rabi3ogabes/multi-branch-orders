<?php

namespace App\Domain\Orders\Events;

use App\Domain\Orders\Models\Order;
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
 * Nobody accepted in time, so the order moved to a sister branch. The old
 * branch's tablet drops it; the new one rings.
 */
#[Tries(BroadcastRetry::TRIES)]
#[Backoff(BroadcastRetry::BACKOFF)]
class OrderRerouted implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public Order $order,
        public int $fromBranchId,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('branch.'.$this->fromBranchId),
            new PrivateChannel('branch.'.$this->order->branch_id),
            new PrivateChannel('order.'.$this->order->id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'order.rerouted';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->order->id,
            'code' => $this->order->code,
            'from_branch_id' => $this->fromBranchId,
            'branch_id' => $this->order->branch_id,
            'promised_at' => $this->order->promised_at?->toIso8601String(),
        ];
    }
}
