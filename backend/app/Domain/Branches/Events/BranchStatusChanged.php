<?php

namespace App\Domain\Branches\Events;

use App\Domain\Branches\Models\Branch;
use App\Domain\Shared\Queue\BroadcastRetry;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\SerializesModels;

/**
 * The system changed a branch's status (busy, paused, back to open).
 * The restaurant app shows a banner; HQ sees it on the control tower.
 */
#[Tries(BroadcastRetry::TRIES)]
#[Backoff(BroadcastRetry::BACKOFF)]
class BranchStatusChanged implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public Branch $branch,
        public string $reason,
        public int $load,
    ) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel('branch.'.$this->branch->id)];
    }

    public function broadcastAs(): string
    {
        return 'branch.status_changed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [
            'branch_id' => $this->branch->id,
            'status' => $this->branch->status->value,
            'paused_until' => $this->branch->paused_until?->toIso8601String(),
            'reason' => $this->reason,
            'load' => $this->load,
            'capacity' => $this->branch->max_parallel_orders,
        ];
    }
}
