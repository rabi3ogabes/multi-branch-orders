<?php

namespace App\Domain\Menu\Events;

use App\Domain\Shared\Queue\BroadcastRetry;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;

/**
 * The kitchen marked a product or option sold out, or back in stock.
 * Every tablet of the branch refreshes its stock screen.
 */
#[Tries(BroadcastRetry::TRIES)]
#[Backoff(BroadcastRetry::BACKOFF)]
class MenuStockChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;

    public function __construct(
        public int $branchId,
        public string $type,
        public int $id,
        public bool $available,
        public ?CarbonImmutable $outOfStockUntil,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('branch.'.$this->branchId)];
    }

    public function broadcastAs(): string
    {
        return 'menu.stock_changed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'type' => $this->type,
            'id' => $this->id,
            'available' => $this->available,
            'out_of_stock_until' => $this->outOfStockUntil?->toIso8601ZuluString(),
        ];
    }
}
