<?php

namespace App\Domain\Analytics\PrepTime;

use App\Domain\Branches\Models\Branch;
use App\Domain\Shared\Settings\SettingsService;

/**
 * Settings of the v2 prep-time model, read per branch with inline defaults:
 *
 *   prep.v2_enabled              true     use v2 where a branch has an active model
 *   prep.v2_window_days          60       days of history to train on
 *   prep.v2_min_samples          200      finished orders needed (after trimming)
 *   prep.v2_min_improvement_pct  5        hold-out MAE must beat v1 by this %
 *   prep.v2_ridge_lambda         0.05     L2 penalty on standardised features
 *   prep.v2_weekend_days         [5, 6]   ISO weekdays that count as weekend (Fri, Sat)
 */
final class PrepSettings
{
    public function __construct(private readonly SettingsService $settings) {}

    public function enabled(Branch $branch): bool
    {
        return (bool) $this->settings->get('prep.v2_enabled', $branch->settingScope(), true);
    }

    public function windowDays(Branch $branch): int
    {
        return max(1, (int) $this->settings->get('prep.v2_window_days', $branch->settingScope(), 60));
    }

    public function minSamples(Branch $branch): int
    {
        return max(1, (int) $this->settings->get('prep.v2_min_samples', $branch->settingScope(), 200));
    }

    /** As a fraction: 5 % → 0.05. */
    public function minImprovement(Branch $branch): float
    {
        $percent = (float) $this->settings->get('prep.v2_min_improvement_pct', $branch->settingScope(), 5);

        return min(0.95, max(0.0, $percent / 100));
    }

    public function ridgeLambda(Branch $branch): float
    {
        return max(0.0, (float) $this->settings->get('prep.v2_ridge_lambda', $branch->settingScope(), 0.05));
    }

    /**
     * @return list<int>
     */
    public function weekendDays(Branch $branch): array
    {
        $days = $this->settings->get('prep.v2_weekend_days', $branch->settingScope(), [5, 6]);

        return array_values(array_filter(
            array_map(fn ($day) => (int) $day, is_array($days) ? $days : [5, 6]),
            fn (int $day) => $day >= 1 && $day <= 7,
        ));
    }

    public function queueFactor(Branch $branch): int
    {
        return (int) $this->settings->get('order.queue_factor_minutes', $branch->settingScope(), 2);
    }
}
