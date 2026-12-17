<?php

namespace App\Domain\Analytics\ControlTower\Listeners;

use App\Domain\Analytics\ControlTower\AlertFeed;
use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Branches\Events\BranchStatusChanged;
use Carbon\CarbonImmutable;

/**
 * Feed item when the overload guard pauses a branch (reason "overloaded").
 * Manual pauses and busy / recovered changes are left out. A branch that
 * keeps flapping gets one item per pause window.
 */
final class RecordBranchAutoPause
{
    public const REASON = 'overloaded';

    public function __construct(private readonly AlertFeed $feed) {}

    public function handle(BranchStatusChanged $event): void
    {
        if ($event->reason !== self::REASON) {
            return;
        }

        $branch = $event->branch;
        $now = CarbonImmutable::now();
        $until = $branch->paused_until;
        $minutes = $until === null ? 0 : max(1, (int) round($now->diffInMinutes($until)));
        if ($this->feed->exists(AlertKind::BranchPaused, branchId: $branch->id, since: $now->subMinutes(max(1, $minutes)))) {
            return;
        }

        $this->feed->record(
            AlertKind::BranchPaused,
            AlertSeverity::Warning,
            companyId: $branch->company_id,
            brandId: $branch->brand_id,
            branchId: $branch->id,
            replace: [
                'branch' => $branch->name_en,
                'minutes' => $minutes,
                'load' => $event->load,
                'capacity' => $branch->max_parallel_orders,
            ],
            meta: ['paused_until' => $until?->toIso8601ZuluString()],
            now: $now,
        );
    }
}
