<?php

namespace App\Domain\Orders\Support;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Events\BranchStatusChanged;
use App\Domain\Branches\Models\Branch;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;

/**
 * Self-throttling. When a kitchen fills up the branch goes busy (longer
 * ETAs); past a hard limit it pauses new orders for a few minutes. It only
 * ever undoes what it did itself: a busy or pause set by a manager stays.
 */
final class OverloadGuard
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly BranchLoad $load,
    ) {}

    public function evaluate(Branch $branch, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();
        $scope = $branch->settingScope();
        $capacity = max(1, $branch->max_parallel_orders);
        $count = $this->load->count($branch);
        $busyAt = $capacity * (int) $this->settings->get('order.busy_at_percent', $scope, 100) / 100;
        $pauseAt = $capacity * (int) $this->settings->get('order.pause_at_percent', $scope, 150) / 100;

        $status = $branch->effectiveStatus($now);
        $ours = $branch->auto_throttled || $status === BranchStatus::Open;

        if ($status === BranchStatus::Closed || ! $ours) {
            return;
        }

        if ($count >= $pauseAt && $status !== BranchStatus::Paused) {
            $minutes = (int) $this->settings->get('order.overload_pause_minutes', $scope, 10);
            $this->apply($branch, BranchStatus::Paused, $now->addMinutes($minutes), 'overloaded', $count);
        } elseif ($count >= $busyAt && $count < $pauseAt && $status === BranchStatus::Open) {
            $this->apply($branch, BranchStatus::Busy, null, 'busy', $count);
        } elseif ($count < $busyAt && $branch->auto_throttled && $status !== BranchStatus::Open) {
            $this->apply($branch, BranchStatus::Open, null, 'recovered', $count);
        } elseif ($branch->auto_throttled && $branch->status === BranchStatus::Paused && $status === BranchStatus::Open) {
            // The overload pause ran out: tidy the stored status.
            $this->apply($branch, BranchStatus::Open, null, 'recovered', $count);
        }
    }

    private function apply(Branch $branch, BranchStatus $status, ?CarbonImmutable $pausedUntil, string $reason, int $load): void
    {
        $branch->forceFill([
            'status' => $status,
            'paused_until' => $pausedUntil,
            'auto_throttled' => $status !== BranchStatus::Open,
        ])->save();

        BranchStatusChanged::dispatch($branch, $reason, $load);
    }
}
