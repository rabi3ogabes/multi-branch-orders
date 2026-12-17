<?php

namespace App\Domain\Analytics\Reports\Support;

use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;

/**
 * Report settings, read at company level with inline defaults:
 *
 * - reports.prep_tolerance_minutes (5): a prep prediction is "accurate"
 *   when the actual prep time is within ± this many minutes.
 * - reports.on_time_grace_minutes (0): a delivery is on time when it was
 *   delivered no later than the promised time plus this grace.
 * - reports.repeat_window_days (30): "repeat customer" window after the
 *   first order.
 * - reports.cohort_months (6): retention columns in the cohort report.
 */
final class ReportSettings
{
    public function __construct(private readonly SettingsService $settings) {}

    public function prepTolerance(int $companyId): int
    {
        return $this->int('reports.prep_tolerance_minutes', $companyId, 5, 0, 60);
    }

    public function onTimeGrace(int $companyId): int
    {
        return $this->int('reports.on_time_grace_minutes', $companyId, 0, 0, 60);
    }

    public function repeatWindowDays(int $companyId): int
    {
        return $this->int('reports.repeat_window_days', $companyId, 30, 1, 365);
    }

    public function cohortMonths(int $companyId): int
    {
        return $this->int('reports.cohort_months', $companyId, 6, 1, 12);
    }

    private function int(string $key, int $companyId, int $default, int $min, int $max): int
    {
        $value = $this->settings->get($key, new SettingScope($companyId), $default);

        return is_numeric($value) ? max($min, min($max, (int) $value)) : $default;
    }
}
