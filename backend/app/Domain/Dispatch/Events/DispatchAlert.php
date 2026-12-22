<?php

namespace App\Domain\Dispatch\Events;

use App\Domain\Dispatch\Enums\AlertReason;
use App\Domain\Shared\Queue\BroadcastRetry;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;

/** HQ needs to look at a trip: `dispatch.alert` on `dispatch.{companyId}`. */
#[Tries(BroadcastRetry::TRIES)]
#[Backoff(BroadcastRetry::BACKOFF)]
class DispatchAlert implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public int $companyId,
        public int $tripId,
        public int $branchId,
        public AlertReason $reason,
        public CarbonImmutable $since,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('dispatch.'.$this->companyId)];
    }

    public function broadcastAs(): string
    {
        return 'dispatch.alert';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'trip_id' => $this->tripId,
            'branch_id' => $this->branchId,
            'reason' => $this->reason->value,
            'since' => $this->since->toIso8601ZuluString(),
        ];
    }
}
