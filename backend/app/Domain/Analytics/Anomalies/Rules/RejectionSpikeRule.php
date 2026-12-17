<?php

namespace App\Domain\Analytics\Anomalies\Rules;

use App\Domain\Analytics\Anomalies\Anomaly;
use App\Domain\Analytics\Anomalies\AnomalyRule;
use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * A branch losing far more orders than usual. An order is lost when it was
 * never accepted and ended rejected, cancelled (by either side) or refunded;
 * the rate is lost / decided (accepted or lost) orders placed in the last
 * analytics.rejection_window_hours. It fires when, with at least
 * analytics.rejection_min_orders decided orders in the window, the rate
 * reaches analytics.rejection_spike_factor × the branch's baseline (the
 * analytics.rejection_baseline_days before the window) and at least
 * analytics.rejection_min_rate_percent. A baseline thinner than the minimum
 * volume is ignored (the floor alone applies).
 */
final class RejectionSpikeRule implements AnomalyRule
{
    private const LOST = [
        OrderStatus::Rejected, OrderStatus::CancelledByCustomer,
        OrderStatus::CancelledByBranch, OrderStatus::Refunded,
    ];

    public function __construct(private readonly SettingsService $settings) {}

    public function detect(CarbonImmutable $now): array
    {
        $found = [];

        Branch::withoutGlobalScopes()->where('is_active', true)->orderBy('id')->each(function (Branch $branch) use ($now, &$found) {
            $scope = $branch->settingScope();
            if (! (bool) $this->settings->get('analytics.anomaly_alerts', $scope, true)) {
                return;
            }

            $hours = max(1, (int) $this->settings->get('analytics.rejection_window_hours', $scope, 3));
            $baselineDays = max(1, (int) $this->settings->get('analytics.rejection_baseline_days', $scope, 14));
            $minOrders = max(1, (int) $this->settings->get('analytics.rejection_min_orders', $scope, 8));
            $factor = max(1.0, (float) $this->settings->get('analytics.rejection_spike_factor', $scope, 2.0));
            $floor = max(0.0, (float) $this->settings->get('analytics.rejection_min_rate_percent', $scope, 20));

            $windowStart = $now->subHours($hours);
            [$recentLost, $recentDecided] = $this->counts($branch->id, $windowStart, $now);
            if ($recentDecided < $minOrders) {
                return;
            }

            [$baseLost, $baseDecided] = $this->counts($branch->id, $windowStart->subDays($baselineDays), $windowStart);
            $baseRate = $baseDecided >= $minOrders ? $baseLost * 100 / $baseDecided : null;
            $rate = $recentLost * 100 / $recentDecided;
            $threshold = max($floor, $baseRate === null ? 0.0 : $baseRate * $factor);

            if ($rate < $threshold || $recentLost === 0) {
                return;
            }

            $found[] = new Anomaly(
                kind: AlertKind::RejectionSpike,
                severity: AlertSeverity::Critical,
                companyId: $branch->company_id,
                audience: Anomaly::TO_BRANCH,
                replace: [
                    'branch' => $branch->name_en,
                    'rate' => (int) round($rate),
                    'baseline' => $baseRate === null ? '—' : (int) round($baseRate).'%',
                    'lost' => $recentLost,
                    'orders' => $recentDecided,
                    'hours' => $hours,
                ],
                meta: [
                    'rate_percent' => round($rate, 1),
                    'baseline_percent' => $baseRate === null ? null : round($baseRate, 1),
                    'threshold_percent' => round($threshold, 1),
                    'lost' => $recentLost,
                    'decided' => $recentDecided,
                    'baseline_lost' => $baseLost,
                    'baseline_decided' => $baseDecided,
                    'window_hours' => $hours,
                ],
                branch: $branch,
            );
        });

        return $found;
    }

    /**
     * Lost and decided orders placed in [$from, $to).
     *
     * @return array{0: int, 1: int}
     */
    private function counts(int $branchId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $base = fn (): Builder => Order::withoutGlobalScopes()
            ->where('branch_id', $branchId)
            ->where('created_at', '>=', $from)
            ->where('created_at', '<', $to);

        $lost = $base()->whereNull('accepted_at')->whereIn('status', array_map(fn (OrderStatus $s) => $s->value, self::LOST))->count();
        $accepted = $base()->whereNotNull('accepted_at')->count();

        return [$lost, $lost + $accepted];
    }
}
