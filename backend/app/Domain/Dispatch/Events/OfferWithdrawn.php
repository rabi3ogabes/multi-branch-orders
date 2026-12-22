<?php

namespace App\Domain\Dispatch\Events;

use App\Domain\Dispatch\Enums\OfferWithdrawReason;
use App\Domain\Shared\Queue\BroadcastRetry;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;

/** The offer left the driver's screen: `offer.withdrawn` on `driver.{userId}`. */
#[Tries(BroadcastRetry::TRIES)]
#[Backoff(BroadcastRetry::BACKOFF)]
class OfferWithdrawn implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $userId,
        public int $offerId,
        public OfferWithdrawReason $reason,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('driver.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'offer.withdrawn';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['offer_id' => $this->offerId, 'reason' => $this->reason->value];
    }
}
