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
 * The road. A delivery that left the kitchen and still isn't with the
 * customer more than notifications.late_delivery_minutes after its promised
 * time alerts the branch managers once, whatever the driver's phone says;
 * the log row of that alert is the "already alerted" marker. (Late in the
 * kitchen is SlaMonitor's.) Orders promised more than a day ago are left
 * alone. Runs every minute with the prep-time SLA (notifications:watch-sla).
 */
final class LateDeliveryMonitor
{
    public const EVENT = 'manager.'.ManagerAlerts::LATE_DELIVERY;

    /** Out of the kitchen, not yet with the customer. */
    private const STATUSES = [
        OrderStatus::Ready,
        OrderStatus::DriverAssigned,
        OrderStatus::DriverAtBranch,
        OrderStatus::PickedUp,
        OrderStatus::OnTheWay,
        OrderStatus::Arrived,
    ];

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
            ->where('type', OrderType::Delivery->value)
            ->whereIn('status', self::STATUSES)
            ->whereBetween('promised_at', [$now->subDay(), $now->subMinute()])
            ->whereNotIn('id', NotificationLog::query()->select('order_id')->where('event', self::EVENT)->whereNotNull('order_id'))
            ->orderBy('promised_at')
            ->each(function (Order $order) use ($now, &$alerted, &$branches) {
                $branch = $branches[$order->branch_id] ??= Branch::withoutGlobalScopes()->find($order->branch_id);
                if ($branch === null || $order->promised_at === null) {
                    return;
                }

                $scope = $branch->settingScope();
                if (! (bool) $this->settings->get('notifications.late_delivery_alerts', $scope, true)) {
                    return;
                }

                $limit = max(1, (int) $this->settings->get('notifications.late_delivery_minutes', $scope, 20));
                $late = (int) floor($order->promised_at->diffInMinutes($now));
                if ($late < $limit) {
                    return;
                }

                $this->alerts->lateDelivery($order, $late);
                $alerted++;
            });

        return $alerted;
    }
}
