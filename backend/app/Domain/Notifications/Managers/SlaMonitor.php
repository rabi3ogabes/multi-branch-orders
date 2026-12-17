<?php

namespace App\Domain\Notifications\Managers;

use App\Domain\Branches\Models\Branch;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;

/**
 * The prep-time SLA. An accepted order breaches it when it is still accepted
 * or preparing more than notifications.sla_prep_grace_minutes after its
 * predicted ready time (orders.ready_at, set from the prep-time prediction
 * at acceptance). Each breach alerts the branch managers once; the log row
 * of that alert is the "already alerted" marker. Runs every minute
 * (notifications:watch-sla).
 */
final class SlaMonitor
{
    public const EVENT = 'manager.'.ManagerAlerts::SLA_BREACH;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly ManagerAlerts $alerts,
    ) {}

    /** @return int orders alerted */
    public function sweep(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $alerted = 0;
        $branches = [];

        Order::withoutGlobalScopes()
            ->whereIn('status', [OrderStatus::Accepted, OrderStatus::Preparing])
            ->whereNotNull('ready_at')
            ->where('ready_at', '<=', $now)
            ->whereNotIn('id', NotificationLog::query()->select('order_id')->where('event', self::EVENT)->whereNotNull('order_id'))
            ->orderBy('ready_at')
            ->each(function (Order $order) use ($now, &$alerted, &$branches) {
                $branch = $branches[$order->branch_id] ??= Branch::withoutGlobalScopes()->find($order->branch_id);
                if ($branch === null || $order->ready_at === null) {
                    return;
                }

                $scope = $branch->settingScope();
                if (! (bool) $this->settings->get('notifications.sla_alerts', $scope, true)) {
                    return;
                }

                $grace = max(0, (int) $this->settings->get('notifications.sla_prep_grace_minutes', $scope, 10));
                $late = (int) floor($order->ready_at->diffInMinutes($now));
                if ($late < $grace || $late < 1) {
                    return;
                }

                $this->alerts->slaBreach($order, $late);
                $alerted++;
            });

        return $alerted;
    }
}
