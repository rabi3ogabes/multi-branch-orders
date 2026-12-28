<?php

namespace App\Domain\Notifications\Customer;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Notifications\Router\Notification;
use App\Domain\Notifications\Router\NotificationContent;
use App\Domain\Notifications\Router\NotificationKind;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;

/**
 * The order updates a customer cares about, as routable notifications:
 *
 *   accepted (with the ETA) · on the way · driver at the door · delivered
 *   ready for pickup (pickup orders) · cancelled by the branch or rejected
 *   delivery failed · moved to a sister branch (routine: in-app only)
 *
 * Kitchen steps (preparing, ready for a delivery, driver assigned …) and the
 * customer's own cancellation are not notified: the tracking page shows them.
 *
 * Push payload contract (customer app):
 *   data {type: 'order.status', order_id, order_code, status, link: '/orders/{code}'}
 *   plus a notification block (title, body) and the same link on tap.
 * WhatsApp: the service text carries the public tracking link; the approved
 * template `order_status_update` takes {{1}} code, {{2}} status, {{3}} link.
 */
final class CustomerOrderMessages
{
    public const TEMPLATE = 'order_status_update';

    public const PUSH_TYPE = 'order.status';

    /**
     * Which update the customer gets for a change, or null for none. A
     * manager's step back is silent, and an order accepted in passing (set
     * straight from new to preparing or ready) is still "accepted".
     */
    public function updateFor(Order $order, ?OrderStatus $from, OrderStatus $to): ?OrderStatus
    {
        if ($from !== null && $to->isBefore($from)) {
            return null;
        }
        if ($this->keyFor($order, $to) !== null) {
            return $to;
        }

        return $from?->step() === 0 && in_array($to, [OrderStatus::Preparing, OrderStatus::Ready], true) ? OrderStatus::Accepted : null;
    }

    /** The message for a new status, or null when the customer is not told. */
    public function forStatus(Order $order, OrderStatus $status): ?Notification
    {
        $key = $this->keyFor($order, $status);

        return $key === null ? null : $this->build($order, $status, $key, urgent: true);
    }

    private function keyFor(Order $order, OrderStatus $status): ?string
    {
        return match (true) {
            $status === OrderStatus::Accepted => 'accepted',
            $status === OrderStatus::OnTheWay => 'on_the_way',
            $status === OrderStatus::Arrived => 'arrived',
            $status === OrderStatus::Delivered && $order->type === OrderType::Delivery => 'delivered',
            $status === OrderStatus::Ready && $order->type === OrderType::Pickup => 'ready',
            $status === OrderStatus::Ready && $order->type === OrderType::DriveThru => 'ready_drive_thru',
            $status === OrderStatus::Rejected, $status === OrderStatus::CancelledByBranch => 'cancelled',
            $status === OrderStatus::FailedDelivery => 'failed',
            default => null,
        };
    }

    /** The order moved to a sister branch: shown live on the tracking page only. */
    public function forReroute(Order $order): Notification
    {
        return $this->build($order, $order->status, 'rerouted', urgent: false);
    }

    private function build(Order $order, OrderStatus $status, string $key, bool $urgent): Notification
    {
        $branch = Branch::withoutGlobalScopes()->find($order->branch_id);
        $brand = Brand::withoutGlobalScopes()->find($order->brand_id);
        $link = '/orders/'.$order->code;
        $tracking = $order->trackingUrl();
        $timezone = $branch !== null ? $branch->timezone : 'UTC';
        $eta = $this->eta($order, $key);

        $content = function (string $locale) use ($order, $status, $key, $branch, $brand, $link, $tracking, $timezone, $eta): NotificationContent {
            $replace = [
                'code' => $order->code,
                'brand' => $brand?->localized('name', $locale) ?? '',
                'branch' => $branch?->localized('name', $locale) ?? '',
                'time' => $eta?->setTimezone($timezone)->format('H:i') ?? '',
            ];
            $title = __('notifications.order.'.$key.'_title', $replace, $locale);
            $body = __('notifications.order.'.$this->bodyKey($order, $key), $replace, $locale);
            $url = $tracking ?? rtrim((string) config('app.url'), '/').$link;

            return new NotificationContent(
                title: $title,
                body: $body,
                whatsappText: $title."\n".$body."\n\n".__('notifications.order.track_line', ['link' => $url], $locale),
                templateParams: [$order->code, $status->label($locale), $url],
                mailLines: [$body],
                actionUrl: $url,
                actionLabel: __('notifications.order.track_action', [], $locale),
            );
        };

        return new Notification(
            event: 'order.'.$key,
            kind: NotificationKind::OrderUpdate,
            app: ClientApp::Customer,
            inApp: true,
            urgent: $urgent,
            pushData: [
                'type' => self::PUSH_TYPE,
                'order_id' => (string) $order->id,
                'order_code' => $order->code,
                'status' => $status->value,
                'link' => $link,
            ],
            content: $content,
            link: $link,
            collapseKey: 'order-'.$order->code,
            whatsappTemplate: self::TEMPLATE,
            companyId: $order->company_id,
            brandId: $order->brand_id,
            branchId: $order->branch_id,
            orderId: $order->id,
            meta: ['status' => $status->value],
        );
    }

    private function bodyKey(Order $order, string $key): string
    {
        if ($key === 'accepted') {
            return match ($order->type) {
                OrderType::Pickup => 'accepted_body_pickup',
                OrderType::DriveThru => 'accepted_body_drive_thru',
                OrderType::Delivery => 'accepted_body_delivery',
            };
        }

        return $key.'_body';
    }

    /** Arrival (delivery) or ready time (pickup) to promise, in UTC. */
    private function eta(Order $order, string $key): ?CarbonImmutable
    {
        if ($key === 'accepted' && $order->type->collected()) {
            return $order->ready_at ?? $order->promised_at;
        }

        return $order->promised_at
            ?? CarbonImmutable::now()->addMinutes(max(1, $order->quoted_eta_min));
    }
}
