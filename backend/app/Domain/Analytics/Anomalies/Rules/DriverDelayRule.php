<?php

namespace App\Domain\Analytics\Anomalies\Rules;

use App\Domain\Analytics\Anomalies\Anomaly;
use App\Domain\Analytics\Anomalies\AnomalyRule;
use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Branches\Models\Company;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;

/**
 * A driver who keeps running late. Over the last
 * analytics.driver_window_hours it counts, per driver:
 *
 * - late deliveries: delivered more than analytics.driver_late_grace_minutes
 *   after the promised time, when the kitchen was not the cause (the food
 *   was ready within the same grace of its predicted time, or either time is
 *   unknown);
 * - slow pickups: more than analytics.driver_slow_pickup_minutes from
 *   accepting the trip to reaching the branch (or still on the way).
 *
 * Fires at analytics.driver_delay_count delays or more. Settings are read
 * at company level.
 */
final class DriverDelayRule implements AnomalyRule
{
    public function __construct(private readonly SettingsService $settings) {}

    public function detect(CarbonImmutable $now): array
    {
        $found = [];

        foreach (Company::query()->orderBy('id')->pluck('id') as $companyId) {
            $scope = new SettingScope((int) $companyId);
            if (! (bool) $this->settings->get('analytics.anomaly_alerts', $scope, true)) {
                continue;
            }

            $hours = max(1, (int) $this->settings->get('analytics.driver_window_hours', $scope, 12));
            $needed = max(1, (int) $this->settings->get('analytics.driver_delay_count', $scope, 3));
            $grace = max(0, (int) $this->settings->get('analytics.driver_late_grace_minutes', $scope, 10));
            $slow = max(1, (int) $this->settings->get('analytics.driver_slow_pickup_minutes', $scope, 15));
            $since = $now->subHours($hours);

            $drivers = Driver::withoutGlobalScopes()->with('user')->where('company_id', $companyId)->get()->keyBy('user_id');
            if ($drivers->isEmpty()) {
                continue;
            }

            /** @var array<int, array<string, int>> $tally drivers.id → late / slow counts */
            $tally = [];

            Order::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->whereIn('driver_id', $drivers->keys()->all())
                ->where('delivered_at', '>=', $since)
                ->whereNotNull('promised_at')
                ->get(['id', 'driver_id', 'promised_at', 'delivered_at', 'ready_at', 'ready_actual_at'])
                ->each(function (Order $order) use ($drivers, $grace, &$tally) {
                    $driver = $drivers->get($order->driver_id);
                    if ($driver === null || $order->delivered_at === null || $order->promised_at === null) {
                        return;
                    }
                    $late = $order->delivered_at->gt($order->promised_at->addMinutes($grace));
                    $kitchenLate = $order->ready_at !== null && $order->ready_actual_at !== null
                        && $order->ready_actual_at->gt($order->ready_at->addMinutes($grace));
                    if ($late && ! $kitchenLate) {
                        $tally[$driver->id]['late'] = ($tally[$driver->id]['late'] ?? 0) + 1;
                    }
                });

            Trip::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->whereNotNull('driver_id')
                ->where('assigned_at', '>=', $since)
                ->where(fn ($q) => $q->whereNotNull('arrived_branch_at')->orWhere('status', TripStatus::Assigned->value))
                ->get(['id', 'driver_id', 'assigned_at', 'arrived_branch_at'])
                ->each(function (Trip $trip) use ($now, $slow, &$tally) {
                    if ($trip->assigned_at === null || $trip->driver_id === null) {
                        return;
                    }
                    $reached = $trip->arrived_branch_at ?? $now;
                    if ($trip->assigned_at->addMinutes($slow)->lt($reached)) {
                        $tally[$trip->driver_id]['slow'] = ($tally[$trip->driver_id]['slow'] ?? 0) + 1;
                    }
                });

            $byId = $drivers->keyBy('id');
            foreach ($tally as $driverId => $counts) {
                $late = $counts['late'] ?? 0;
                $slowCount = $counts['slow'] ?? 0;
                $driver = $byId->get($driverId);
                if ($driver === null || $late + $slowCount < $needed) {
                    continue;
                }

                $found[] = new Anomaly(
                    kind: AlertKind::DriverDelays,
                    severity: AlertSeverity::Warning,
                    companyId: (int) $companyId,
                    audience: Anomaly::TO_HQ,
                    replace: [
                        'driver' => $driver->user->name,
                        'count' => $late + $slowCount,
                        'late' => $late,
                        'slow' => $slowCount,
                        'hours' => $hours,
                    ],
                    meta: ['late_deliveries' => $late, 'slow_pickups' => $slowCount, 'window_hours' => $hours],
                    driverId: $driver->id,
                );
            }
        }

        return $found;
    }
}
