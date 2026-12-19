<?php

namespace App\Domain\Orders\Events;

use App\Domain\Orders\Models\Order;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A drive-thru customer said they set off ("on_the_way") or that they are
 * at the branch ("arrived"). The branch board shows the car and lane; an
 * arrival also wakes the tablet.
 */
class CustomerCheckedIn implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public const ON_THE_WAY = 'on_the_way';

    public const ARRIVED = 'arrived';

    public function __construct(public Order $order, public string $kind) {}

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
            'at' => now()->toIso8601String(),
        ];
    }
}
