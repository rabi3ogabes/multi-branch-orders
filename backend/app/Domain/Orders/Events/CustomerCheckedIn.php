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
 * A drive-thru customer said they set off ("on_the_way") or that they are
 * at the branch ("arrived"), or their shared location brought them close
 * ("close": start the bag) or just moved ("located"); or, for an order with
 * a pickup time, that its kitchen start came ("start"). The branch board shows
 * the car, lane and distance; an arrival also wakes the tablet. "released"
 * says the kitchen was holding the order for this signal: start it now.
 */
#[Tries(BroadcastRetry::TRIES)]
#[Backoff(BroadcastRetry::BACKOFF)]
class CustomerCheckedIn implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public const ON_THE_WAY = 'on_the_way';

    public const ARRIVED = 'arrived';

    /** Their shared location came within the branch's approach distance. */
    public const CLOSE = 'close';

    /** Their shared location moved (sent at most every CheckIns::BOARD_SECONDS). */
    public const LOCATED = 'located';

    /** Not the customer: the kitchen start of their pickup-time order came (always released). */
    public const START = 'start';

    /**
     * @param  bool  $released  the kitchen was holding the order for this signal: start it now
     */
    public function __construct(public Order $order, public string $kind, public bool $released = false) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('branch.'.$this->order->branch_id),
            new PrivateChannel('order.'.$this->order->id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'order.customer_checked_in';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'id' => $this->order->id,
            'code' => $this->order->code,
            'branch_id' => $this->order->branch_id,
            'kind' => $this->kind,
            'lane' => $this->order->lane,
            'distance_m' => $this->order->customer_distance_m,
            'released' => $this->released,
            'at' => now()->toIso8601String(),
        ];
    }
}
