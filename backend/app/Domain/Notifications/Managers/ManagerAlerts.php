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

/**
 * Alerts to a branch's managers, routed per manager (push to the restaurant
 * app first, then WhatsApp, then e-mail):
 *
 * - unaccepted: an order still ringing after the manager-escalation delay
 *   (order.escalate_manager_after_seconds, from the acceptance monitor);
 * - sla_breach: an accepted order still in the kitchen more than
 *   notifications.sla_prep_grace_minutes after its predicted ready time;
 * - low_rating: a customer rated an order at or below the rating campaign's
 *   low_stars (their comment is in the body; an apology voucher went out).
 *
 * Restaurant-app push contract:
 *   data {type: 'manager.alert', kind: 'unaccepted'|'sla_breach'|'low_rating', order_id, order_code, branch_id}
 *   (low_rating adds `stars`)
 *   plus a notification block (title, body).
 * WhatsApp outside the window needs notifications.paid_whatsapp_manager_alerts
 * and the approved utility template `manager_alert`: {{1}} title, {{2}} body.
 */
final class ManagerAlerts
{
    public const UNACCEPTED = 'unaccepted';

    public const SLA_BREACH = 'sla_breach';

    public const LOW_RATING = 'low_rating';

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

        return $reached;
    }
}
