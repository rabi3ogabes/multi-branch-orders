<?php

namespace App\Domain\Dispatch\Events;

use App\Domain\Dispatch\Enums\WithdrawReason;
use App\Domain\Shared\Queue\BroadcastRetry;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;

/** The trip was taken away from the driver: `trip.withdrawn` on `driver.{userId}`, plus a push. */
#[Tries(BroadcastRetry::TRIES)]
#[Backoff(BroadcastRetry::BACKOFF)]
class TripWithdrawn implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $userId,
        public int $tripId,
        public WithdrawReason $reason,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('driver.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'trip.withdrawn';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['trip_id' => $this->tripId, 'reason' => $this->reason->value];
    }
}
