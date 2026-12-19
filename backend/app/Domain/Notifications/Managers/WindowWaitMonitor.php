<?php

namespace App\Domain\Notifications\Managers;

use App\Domain\Branches\Models\Branch;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;

/**
 * The drive-thru window. A car that checked in ("I'm here", or its shared
 * location pulling up) and is still waiting for its order more than
 * notifications.drive_thru_wait_minutes later alerts the branch managers
 * once; the log row of that alert is the "already alerted" marker. Cars
 * that arrived more than a day ago are left alone. Runs every minute with
 * the prep-time SLA (notifications:watch-sla).
 */
final class WindowWaitMonitor
{
    public const EVENT = 'manager.'.ManagerAlerts::CAR_WAITING;

    public function __construct(
        private readonly SettingsService $settings,
        private readonly ManagerAlerts $alerts,
    ) {}

    /** @return int cars alerted */
    public function sweep(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $alerted = 0;
        $branches = [];

        Order::withoutGlobalScopes()
            ->where('type', OrderType::DriveThru->value)
            ->whereIn('status', array_map(fn (OrderStatus $s): string => $s->value, OrderStatus::active()))
            ->whereNotNull('customer_arrived_at')
            ->whereBetween('customer_arrived_at', [$now->subDay(), $now->subMinute()])
            ->whereNotIn('id', NotificationLog::query()->select('order_id')->where('event', self::EVENT)->whereNotNull('order_id'))
            ->orderBy('customer_arrived_at')
            ->each(function (Order $order) use ($now, &$alerted, &$branches) {
                $branch = $branches[$order->branch_id] ??= Branch::withoutGlobalScopes()->find($order->branch_id);
                if ($branch === null || $order->customer_arrived_at === null) {
                    return;
                }

                $scope = $branch->settingScope();
                if (! (bool) $this->settings->get('notifications.drive_thru_wait_alerts', $scope, true)) {
                    return;
                }

                $limit = max(1, (int) $this->settings->get('notifications.drive_thru_wait_minutes', $scope, 5));
                $waiting = (int) floor($order->customer_arrived_at->diffInMinutes($now));
                if ($waiting < $limit) {
                    return;
                }

                $this->alerts->carWaiting($order, $waiting);
                $alerted++;
            });

        return $alerted;
    }
}
