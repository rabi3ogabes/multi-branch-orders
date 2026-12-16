<?php

namespace App\Domain\Branches;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Events\BranchStatusChanged;
use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Support\BranchLoad;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * The busy / pause / close-today / open buttons on the restaurant tablet.
 *
 * A manual change always clears `auto_throttled`, so the OverloadGuard never
 * undoes what a person decided. Pause and close-today end on their own
 * (`paused_until`); see Branch::effectiveStatus().
 */
final class BranchControls
{
    public const BUSY = 'busy';

    public const PAUSE = 'pause';

    public const CLOSE_TODAY = 'close_today';

    public const OPEN = 'open';

    public const BUSY_MINUTES = [10, 20, 30];

    public const PAUSE_MINUTES = [15, 30, 60];

    public function __construct(private readonly BranchLoad $load) {}

    public function apply(Branch $branch, string $action, ?int $minutes = null, ?CarbonImmutable $now = null): Branch
    {
        $now ??= CarbonImmutable::now();

        $attributes = match ($action) {
            self::BUSY => ['status' => BranchStatus::Busy, 'busy_extra_minutes' => (int) $minutes, 'paused_until' => null],
            self::PAUSE => ['status' => BranchStatus::Paused, 'paused_until' => $now->addMinutes((int) $minutes)],
            self::CLOSE_TODAY => ['status' => BranchStatus::Closed, 'paused_until' => $branch->hours()->nextDayOpening($now)->utc()],
            self::OPEN => ['status' => BranchStatus::Open, 'busy_extra_minutes' => 0, 'paused_until' => null],
            default => throw new InvalidArgumentException("Unknown branch action [{$action}]."),
        };

        $branch->forceFill([...$attributes, 'auto_throttled' => false])->save();

        BranchStatusChanged::dispatch($branch, 'manual', $this->load->count($branch));

        return $branch;
    }
}
