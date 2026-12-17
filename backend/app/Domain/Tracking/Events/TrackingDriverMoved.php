<?php

namespace App\Domain\Tracking\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The driver's position on the public tracking page, at most once per 5 s
 * per order.
 */
class TrackingDriverMoved implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(
        public string $token,
        public float $lat,
        public float $lng,
        public string $updatedAt,
    ) {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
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
