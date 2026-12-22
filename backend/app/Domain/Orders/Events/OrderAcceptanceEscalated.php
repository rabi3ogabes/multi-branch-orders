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
 * An order is still waiting for "accept".
 * Level 1: re-alarm the tablet, louder. Level 2: alert the branch manager
 * (push + WhatsApp, delivered by the Phase 6 notifications hub).
 */
#[Tries(BroadcastRetry::TRIES)]
#[Backoff(BroadcastRetry::BACKOFF)]
class OrderAcceptanceEscalated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public const REALARM = 1;

    public const MANAGER = 2;

    public function __construct(
        public Order $order,
        public int $level,
        public int $waitingSeconds,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('branch.'.$this->order->branch_id)];
    }

    public function broadcastAs(): string
    {
        return 'order.escalated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->order->id,
            'code' => $this->order->code,
            'level' => $this->level,
            'waiting_seconds' => $this->waitingSeconds,
        ];
    }
}
