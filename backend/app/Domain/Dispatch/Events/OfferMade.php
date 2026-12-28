<?php

namespace App\Domain\Dispatch\Events;

use App\Domain\Dispatch\Presenters\OfferPresenter;
use App\Domain\Shared\Queue\BroadcastRetry;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;

/**
 * A trip was offered to a driver: `offer.new` on `driver.{userId}`, plus a
 * high-priority push (SendDriverPush).
 */
#[Tries(BroadcastRetry::TRIES)]
#[Backoff(BroadcastRetry::BACKOFF)]
class OfferMade implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $offer  the Offer resource
     */
    public function __construct(
        public int $userId,
        public int $offerId,
        public int $tripId,
        public array $offer,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('driver.'.$this->userId)];
    }

    public function broadcastAs(): string
    {
        return 'offer.new';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return ['offer' => [...$this->offer, 'expires_in_s' => $this->secondsLeft()]];
    }

    /** Seconds left now: a queued or retried send goes out later than the offer was made. */
    public function secondsLeft(): float
    {
        $expiresAt = $this->offer['expires_at'] ?? null;

        return is_string($expiresAt) ? OfferPresenter::secondsLeft(CarbonImmutable::parse($expiresAt)) : 0.0;
    }
}
