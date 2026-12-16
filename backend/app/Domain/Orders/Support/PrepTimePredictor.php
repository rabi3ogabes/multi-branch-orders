<?php

namespace App\Domain\Orders\Support;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Shared\Settings\SettingsService;

/**
 * Prep-time prediction, v1 heuristic:
 *
 *   prep = slowest item
 *        + 0.5 × each other line's prep      (different dishes share the cooks)
 *        + 0.25 × each extra unit's prep     (more of the same cooks in one batch)
 *        + queue_factor × orders already cooking
 *        + busy extra minutes while the branch is busy
 *
 * The prediction is stored on the order; the actual prep time is stored when
 * the order is ready, so v2 can learn per branch × hour × weekday.
 */
final class PrepTimePredictor
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly BranchLoad $load,
    ) {}

    /**
     * @param  list<array{minutes: int, quantity: int}>  $lines
     */
    public function predict(Branch $branch, array $lines, ?int $ordersCooking = null): int
    {
        if ($lines === []) {
            return 0;
        }

        usort($lines, fn (array $a, array $b) => $b['minutes'] <=> $a['minutes']);
        $slowest = $lines[0]['minutes'];

        $extra = 0.0;
        foreach ($lines as $i => $line) {
            if ($i > 0) {
                $extra += 0.5 * $line['minutes'];
            }
            $extra += 0.25 * $line['minutes'] * max(0, $line['quantity'] - 1);
        }

        $queueFactor = (int) $this->settings->get('order.queue_factor_minutes', $branch->settingScope(), 2);
        $queue = $queueFactor * ($ordersCooking ?? $this->load->inKitchen($branch));

        return (int) ceil($slowest + $extra + $queue) + $this->busyExtra($branch);
    }

    /** Minutes busy mode adds to every ETA. */
    public function busyExtra(Branch $branch): int
    {
        if ($branch->effectiveStatus() !== BranchStatus::Busy) {
            return 0;
        }

        return $branch->busy_extra_minutes > 0
            ? $branch->busy_extra_minutes
            : (int) $this->settings->get('order.busy_extra_minutes', $branch->settingScope(), 15);
    }

    /** Driving plus handover, for delivery ETAs. */
    public function travelMinutes(Branch $branch, float $distanceKm): int
    {
        $scope = $branch->settingScope();
        $speed = max(1, (int) $this->settings->get('delivery.avg_speed_kmh', $scope, 25));
        $handoff = (int) $this->settings->get('delivery.handoff_minutes', $scope, 5);

        return (int) ceil($distanceKm / $speed * 60) + $handoff;
    }
}
