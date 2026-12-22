<?php

namespace App\Domain\Dispatch\Events;

use App\Domain\Shared\Queue\BroadcastRetry;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;

/**
 * The driver's trip changed: `trip.updated` on `driver.{userId}`. Changes
 * the driver didn't make themselves (an order joined, left or became ready,
 * HQ assigned the trip) also push `driver.trip_updated`.
 */
#[Tries(BroadcastRetry::TRIES)]
#[Backoff(BroadcastRetry::BACKOFF)]
class TripUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const ASSIGNED = 'assigned';

    public const ORDER_ADDED = 'order_added';

    public const ORDER_REMOVED = 'order_removed';

    public const ORDER_READY = 'order_ready';

    /**
     * @param  array<string, mixed>  $trip  the Trip resource
     * @param  string|null  $notify  why the driver should be told (push), null for their own actions
     */
    public function __construct(
        public int $userId,
        public int $tripId,
        public array $trip,
        public ?string $notify = null,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('driver.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'trip.updated';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['trip' => $this->trip];
    }
}
