<?php

namespace App\Domain\Analytics\Anomalies\Rules;

use App\Domain\Analytics\Anomalies\Anomaly;
use App\Domain\Analytics\Anomalies\AnomalyRule;
use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Models\Rating;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;

/**
 * A branch whose food rating slipped. Compares the average food stars of the
 * last analytics.rating_window_days with the branch's baseline (the
 * analytics.rating_baseline_days before that). Fires when both periods have
 * at least analytics.rating_min_count ratings and the average fell by
 * analytics.rating_drop_stars or more; a fall of a full star is critical.
 */
final class RatingDropRule implements AnomalyRule
{
    public function __construct(private readonly SettingsService $settings) {}

    public function detect(CarbonImmutable $now): array
    {
        $found = [];

        Branch::withoutGlobalScopes()->where('is_active', true)->orderBy('id')->each(function (Branch $branch) use ($now, &$found) {
            $scope = $branch->settingScope();
            if (! (bool) $this->settings->get('analytics.anomaly_alerts', $scope, true)) {
                return;
            }

            $days = max(1, (int) $this->settings->get('analytics.rating_window_days', $scope, 7));
            $baselineDays = max(1, (int) $this->settings->get('analytics.rating_baseline_days', $scope, 30));
            $minCount = max(1, (int) $this->settings->get('analytics.rating_min_count', $scope, 8));
            $drop = max(0.1, (float) $this->settings->get('analytics.rating_drop_stars', $scope, 0.5));

            $windowStart = $now->subDays($days);
            [$recentAvg, $recentCount] = $this->average($branch->id, $windowStart, $now);
            if ($recentCount < $minCount) {
                return;
            }

            [$baseAvg, $baseCount] = $this->average($branch->id, $windowStart->subDays($baselineDays), $windowStart);
            if ($baseCount < $minCount || $baseAvg - $recentAvg < $drop - 1e-9) {
                return;
            }

            $fall = $baseAvg - $recentAvg;
            $found[] = new Anomaly(
                kind: AlertKind::RatingDrop,
                severity: $fall >= 1.0 ? AlertSeverity::Critical : AlertSeverity::Warning,
                companyId: $branch->company_id,
                audience: Anomaly::TO_BRAND_AND_HQ,
                replace: [
                    'branch' => $branch->name_en,
                    'recent' => number_format($recentAvg, 1),
                    'baseline' => number_format($baseAvg, 1),
                    'count' => $recentCount,
                    'days' => $days,
                ],
                meta: [
                    'recent_avg' => round($recentAvg, 2),
                    'recent_count' => $recentCount,
                    'baseline_avg' => round($baseAvg, 2),
                    'baseline_count' => $baseCount,
                    'window_days' => $days,
                ],
                branch: $branch,
            );
        });

        return $found;
    }

    /**
     * Average food stars and count of ratings made in [$from, $to).
     *
     * @return array{0: float, 1: int}
     */
    private function average(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = Rating::query()
            ->where('branch_id', $branchId)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to)
            ->selectRaw('count(*) as total, sum(food_stars) as stars')
            ->toBase()
            ->first();

        $count = (int) ($row->total ?? 0);

        return [$count === 0 ? 0.0 : (int) ($row->stars ?? 0) / $count, $count];
    }
}
