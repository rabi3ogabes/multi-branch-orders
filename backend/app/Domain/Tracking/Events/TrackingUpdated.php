<?php

namespace App\Domain\Tracking\Events;

use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Queue\BroadcastRetry;
use App\Domain\Tracking\TrackingPresenter;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\SerializesModels;

/**
 * The order's status or ETA changed: the public tracking page updates.
 * Public channel `track.{token}`: only holders of the link know its name.
 */
#[Tries(BroadcastRetry::TRIES)]
#[Backoff(BroadcastRetry::BACKOFF)]
class TrackingUpdated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(public Order $order) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [new Channel(TrackingPresenter::channel($this->order))];
    }

    public function broadcastAs(): string
    {
        return 'tracking.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return app(TrackingPresenter::class)->update($this->order);
    }
}
