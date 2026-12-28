<?php

namespace App\Domain\Notifications\Managers;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Notifications\Router\Notification;
use App\Domain\Notifications\Router\NotificationContent;
use App\Domain\Notifications\Router\NotificationKind;
use App\Domain\Notifications\Router\NotificationRouter;
use App\Domain\Notifications\Router\Recipient;
use App\Domain\Orders\Models\Order;
use App\Models\User;

/**
 * Alerts to a branch's managers, routed per manager (push to the restaurant
 * app first, then WhatsApp, then e-mail):
 *
 * - unaccepted: an order still ringing after the manager-escalation delay
 *   (order.escalate_manager_after_seconds, from the acceptance monitor);
 * - sla_breach: an accepted order still in the kitchen more than
 *   notifications.sla_prep_grace_minutes after its predicted ready time;
 * - car_waiting: a drive-thru car checked in at the window more than
 *   notifications.drive_thru_wait_minutes ago and still not handed its order
 *   (WindowWaitMonitor);
 * - late_delivery: a delivery out of the kitchen and still not with the customer
 *   more than notifications.late_delivery_minutes after its promised time
 *   (LateDeliveryMonitor);
 * - low_rating: a customer rated an order at or below the rating campaign's
 *   low_stars (their comment is in the body; an apology voucher went out);
 * - anomaly: the control tower's anomaly detector saw a pattern (rejection
 *   spike, rating drop, a driver's repeated delays); not tied to one order,
 *   sent to the recipients the detector picks (branch managers, brand
 *   managers and HQ, or HQ alone).
 *
 * Every order alert also raises ManagerAlertRaised (for the control tower
 * feed), whether or not a manager was reached.
 *
 * Restaurant-app push contract:
 *   data {type: 'manager.alert', kind: 'unaccepted'|'sla_breach'|'car_waiting'|'late_delivery'|'low_rating', order_id, order_code, branch_id}
 *   (low_rating adds `stars`)
 *   anomaly: data {type: 'manager.alert', kind: 'anomaly', anomaly: 'rejection_spike'|'rating_drop'|'driver_delays',
 *   company_id, branch_id?, driver_id?}
 *   plus a notification block (title, body).
 * WhatsApp outside the window needs notifications.paid_whatsapp_manager_alerts
 * and the approved utility template `manager_alert`: {{1}} title, {{2}} body.
 */
final class ManagerAlerts
{
    public const UNACCEPTED = 'unaccepted';

    public const SLA_BREACH = 'sla_breach';

    public const LOW_RATING = 'low_rating';

    public const CAR_WAITING = 'car_waiting';

    public const LATE_DELIVERY = 'late_delivery';

    public const ANOMALY = 'anomaly';

    public const TEMPLATE = 'manager_alert';

    public const PUSH_TYPE = 'manager.alert';

    public function __construct(
        private readonly NotificationRouter $router,
        private readonly BranchManagers $managers,
    ) {}

    /** @return int managers reached */
    public function unaccepted(Order $order, int $waitingSeconds): int
    {
        return $this->send($order, self::UNACCEPTED, (int) max(1, round($waitingSeconds / 60)));
    }

    /** @return int managers reached */
    public function slaBreach(Order $order, int $lateMinutes): int
    {
        return $this->send($order, self::SLA_BREACH, max(1, $lateMinutes));
    }

    /** @return int managers reached */
    public function carWaiting(Order $order, int $waitingMinutes): int
    {
        return $this->send($order, self::CAR_WAITING, max(1, $waitingMinutes));
    }

    /** @return int managers reached */
    public function lateDelivery(Order $order, int $lateMinutes): int
    {
        return $this->send($order, self::LATE_DELIVERY, max(1, $lateMinutes));
    }

    /**
     * @return int managers reached
     */
    public function lowRating(Order $order, int $stars, ?string $comment): int
    {
        return $this->send($order, self::LOW_RATING, 0, [
            'stars' => $stars,
            'comment' => $comment === null || trim($comment) === '' ? '—' : '“'.trim($comment).'”',
        ]);
    }

    /**
     * @param  array<string, string|int>  $extra  more placeholders (low_rating: stars, comment)
     */
    public function notification(Order $order, Branch $branch, string $kind, int $minutes, array $extra = []): Notification
    {
        $content = function (string $locale) use ($order, $branch, $kind, $minutes, $extra): NotificationContent {
            $replace = ['code' => $order->code, 'branch' => $branch->localized('name', $locale), 'minutes' => $minutes, ...$extra];
            $title = __('notifications.manager.'.$kind.'_title', $replace, $locale);
            $body = __('notifications.manager.'.$kind.'_body', $replace, $locale);

            return new NotificationContent(
                title: $title,
                body: $body,
                whatsappText: $title."\n".$body,
                templateParams: [$title, $body],
                mailLines: [$body],
                actionUrl: rtrim((string) config('app.url'), '/').'/admin',
                actionLabel: __('notifications.manager.open_action', [], $locale),
            );
        };

        return new Notification(
            event: 'manager.'.$kind,
            kind: NotificationKind::ManagerAlert,
            app: ClientApp::Restaurant,
            inApp: true,
            urgent: true,
            pushData: [
                'type' => self::PUSH_TYPE,
                'kind' => $kind,
                'order_id' => (string) $order->id,
                'order_code' => $order->code,
                'branch_id' => (string) $branch->id,
                ...(isset($extra['stars']) ? ['stars' => (string) $extra['stars']] : []),
            ],
            content: $content,
            collapseKey: 'alert-'.$order->code,
            whatsappTemplate: self::TEMPLATE,
            companyId: $order->company_id,
            brandId: $order->brand_id,
            branchId: $branch->id,
            orderId: $order->id,
            meta: ['kind' => $kind, 'minutes' => $minutes, ...$extra],
        );
    }

    /** @param array<string, string|int> $extra */
    private function send(Order $order, string $kind, int $minutes, array $extra = []): int
    {
        $branch = Branch::withoutGlobalScopes()->find($order->branch_id);
        if ($branch === null) {
            return 0;
        }

        $notification = $this->notification($order, $branch, $kind, $minutes, $extra);
        $reached = 0;
        foreach ($this->managers->for($branch) as $manager) {
            if ($this->router->route($notification, Recipient::staff($manager))->reached()) {
                $reached++;
            }
        }

        ManagerAlertRaised::dispatch($order, $branch, $kind, $minutes, $extra, $reached);

        return $reached;
    }

    /**
     * An anomaly alert to the given people. Its words come from
     * control_tower.alerts.{rule}.title|body with $replace (the branch name
     * is put in each recipient's language).
     *
     * @param  iterable<User>  $recipients
     * @param  array<string, string|int|float>  $replace
     * @return int people reached
     */
    public function anomaly(iterable $recipients, string $rule, array $replace, int $companyId, ?Branch $branch = null, ?int $driverId = null, ?int $brandId = null): int
    {
        $notification = $this->anomalyNotification($rule, $replace, $companyId, $branch, $driverId, $brandId);
        $reached = 0;
        $seen = [];
        foreach ($recipients as $user) {
            if (isset($seen[$user->id])) {
                continue;
            }
            $seen[$user->id] = true;
            if ($this->router->route($notification, Recipient::staff($user))->reached()) {
                $reached++;
            }
        }

        return $reached;
    }

    /**
     * @param  array<string, string|int|float>  $replace
     */
    public function anomalyNotification(string $rule, array $replace, int $companyId, ?Branch $branch = null, ?int $driverId = null, ?int $brandId = null): Notification
    {
        $content = function (string $locale) use ($rule, $replace, $branch): NotificationContent {
            $replace = array_map(static fn (string|int|float $v): string => (string) $v, $replace);
            if ($branch !== null) {
                $replace['branch'] = $branch->localized('name', $locale);
            }
            $title = __('control_tower.alerts.'.$rule.'.title', $replace, $locale);
            $body = __('control_tower.alerts.'.$rule.'.body', $replace, $locale);

            return new NotificationContent(
                title: $title,
                body: $body,
                whatsappText: $title."\n".$body,
                templateParams: [$title, $body],
                mailLines: [$body],
                actionUrl: rtrim((string) config('app.url'), '/').'/admin/control-tower',
                actionLabel: __('control_tower.notify.open_action', [], $locale),
            );
        };

        return new Notification(
            event: 'manager.'.self::ANOMALY,
            kind: NotificationKind::ManagerAlert,
            app: ClientApp::Restaurant,
            inApp: false,
            urgent: true,
            pushData: [
                'type' => self::PUSH_TYPE,
                'kind' => self::ANOMALY,
                'anomaly' => $rule,
                'company_id' => (string) $companyId,
                ...($branch !== null ? ['branch_id' => (string) $branch->id] : []),
                ...($driverId !== null ? ['driver_id' => (string) $driverId] : []),
            ],
            content: $content,
            collapseKey: 'anomaly-'.$rule.'-'.($branch !== null ? 'b'.$branch->id : ($driverId !== null ? 'd'.$driverId : 'c'.$companyId)),
            whatsappTemplate: self::TEMPLATE,
            companyId: $companyId,
            brandId: $brandId ?? $branch?->brand_id,
            branchId: $branch?->id,
            meta: ['kind' => self::ANOMALY, 'anomaly' => $rule, 'driver_id' => $driverId, 'replace' => $replace],
        );
    }
}
