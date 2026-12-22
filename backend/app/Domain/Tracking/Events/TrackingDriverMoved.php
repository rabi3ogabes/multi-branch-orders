<?php

namespace App\Domain\Tracking\Events;

use App\Domain\Shared\Queue\BroadcastRetry;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;

/**
 * The driver's position on the public tracking page, at most once per 5 s
 * per order.
 *
 * A position is soon replaced by the next one, so it retries quickly (tries at about 0, 1,
 * 3, 7 and 15 s) and only while fresh: a try after FRESH_SECONDS sends nothing, rather than
 * moving the marker back to where the driver was. It never ends in failed jobs.
 */
#[Tries(BroadcastRetry::TRIES)]
#[Backoff(1, 2, 4, 8)]
class TrackingDriverMoved implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;

    /** How long a position is worth showing; shorter than the last retry's wait (15 s). */
    public const int FRESH_SECONDS = 10;

    /** Unix time after which this position is no longer sent. */
    public int $freshUntil;

    public function __construct(
        public string $token,
        public float $lat,
        public float $lng,
        public string $updatedAt,
    ) {
        $this->freshUntil = CarbonImmutable::now()->addSeconds(self::FRESH_SECONDS)->getTimestamp();
    }

    /**
     * No channel once stale: the queued broadcast then finishes without sending.
     *
     * @return list<Channel>
     */
    public function broadcastOn(): array
    {
        if (CarbonImmutable::now()->getTimestamp() > $this->freshUntil) {
            return [];
        }

        return [new Channel('track.'.$this->token)];
    }

    public function broadcastAs(): string
    {
        return 'tracking.driver';
    }

    /** @return array{lat: float, lng: float, updated_at: string} */
    public function broadcastWith(): array
    {
        return ['lat' => $this->lat, 'lng' => $this->lng, 'updated_at' => $this->updatedAt];
    }
}
