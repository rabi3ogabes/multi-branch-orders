<?php

namespace App\Domain\Orders\Support;

use App\Domain\Analytics\PrepTime\ActivePrepModels;
use App\Domain\Analytics\PrepTime\PrepEstimate;
use App\Domain\Analytics\PrepTime\PrepFeatures;
use App\Domain\Analytics\PrepTime\PrepSettings;
use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;

/**
 * Prep-time prediction.
 *
 * v1 heuristic (every branch, and the fallback):
 *
 *   prep = slowest item
 *        + 0.5 × each other line's prep      (different dishes share the cooks)
 *        + 0.25 × each extra unit's prep     (more of the same cooks in one batch)
 *        + queue_factor × orders already cooking
 *        + busy extra minutes while the branch is busy
 *
 * v2 (Phase 8): where the branch has an active model trained nightly on its
 * own history (see App\Domain\Analytics\PrepTime\PrepModelTrainer) and
 * prep.v2_enabled is on, a per-branch ridge regression on the v1 estimate,
 * items, queue, hour of day and weekend replaces the first four terms,
 * clamped to [max(slowest item, 0.5 × v1), 2.5 × v1]; busy extra is still
 * added on top. Without an active model the result is v1, unchanged.
 */
final class PrepTimePredictor
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly BranchLoad $load,
        private readonly ActivePrepModels $models,
        private readonly PrepSettings $prepSettings,
    ) {}

    /**
     * @param  list<array{minutes: int, quantity: int}>  $lines
     */
    public function predict(Branch $branch, array $lines, ?int $ordersCooking = null): int
    {
        return $this->estimate($branch, $lines, $ordersCooking)->minutes;
    }

    /**
     * The prediction and which model made it ("v1" or "v2.<version>").
     *
     * @param  list<array{minutes: int, quantity: int}>  $lines
     */
    public function estimate(Branch $branch, array $lines, ?int $ordersCooking = null): PrepEstimate
    {
        if ($lines === []) {
            return new PrepEstimate(0);
        }

        $queue = $ordersCooking ?? $this->load->inKitchen($branch);
        $v1 = PrepFeatures::v1Minutes($lines, $queue, $this->prepSettings->queueFactor($branch));
        $busy = $this->busyExtra($branch);

        $model = $this->prepSettings->enabled($branch) ? $this->models->for($branch->id) : null;
        if ($model === null) {
            return new PrepEstimate((int) ceil($v1) + $busy);
        }

        $features = PrepFeatures::vector(
            $lines, $queue, $v1, CarbonImmutable::now($branch->timezone), $this->prepSettings->weekendDays($branch),
        );

        return new PrepEstimate($model->minutes($features, PrepFeatures::slowest($lines), $v1) + $busy, $model->label());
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
