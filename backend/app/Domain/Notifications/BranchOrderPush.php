<?php

namespace App\Domain\Notifications;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushSender;
use App\Domain\Orders\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * The restaurant tablet's alarm when the app is in the background or the
 * screen is off: a high-priority data push to every restaurant-app device of
 * the branch's staff. Tokens FCM reports as gone are removed.
 */
final class BranchOrderPush
{
    public const NEW = 'order.new';

    /** Accepted automatically: one chime, no alarm. Apps that don't know it ignore it. */
    public const AUTO_ACCEPTED = 'order.auto_accepted';

    public const ESCALATED = 'order.escalated';

    /** Stop ringing: cancelled, moved to another branch, or answered on another device. */
    public const CANCELLED = 'order.cancelled';

    /** A drive-thru customer is at the branch: take the bag out. */
    public const ARRIVED = 'order.customer_arrived';

    /** A held drive-thru order: its customer set off, start cooking. */
    public const START = 'order.start_now';

    public function __construct(private readonly PushSender $sender) {}

    public function send(Order $order, int $branchId, string $type, int $level = 0): void
    {
        $staffIds = DB::table('branch_user')->where('branch_id', $branchId)->pluck('user_id');
        if ($staffIds->isEmpty()) {
            return;
        }

        $devices = Device::query()
            ->whereIn('user_id', $staffIds)
            ->where('app', ClientApp::Restaurant->value)
            ->get(['id', 'fcm_token', 'locale']);
        if ($devices->isEmpty()) {
            return;
        }

        $itemCount = $order->items()->count();

        // One message per language, so each tablet reads its own.
        foreach ($devices->groupBy(fn (Device $d) => in_array($d->locale, ['ar', 'en'], true) ? $d->locale : 'ar') as $locale => $group) {
            $message = $this->message($order, $branchId, $type, $level, $itemCount, (string) $locale);
            $tokens = array_values($group->pluck('fcm_token')->map(fn (mixed $t): string => (string) $t)->all());

            $gone = $this->sender->send($message, $tokens);
            if ($gone !== []) {
                Device::query()->whereIn('fcm_token', $gone)->delete();
            }
        }
    }

    public function message(Order $order, int $branchId, string $type, int $level, int $itemCount, string $locale): PushMessage
    {
        $titleKey = match ($type) {
            self::AUTO_ACCEPTED => 'restaurant.push.auto_accepted_title',
            self::ESCALATED => 'restaurant.push.escalated_title',
            self::CANCELLED => 'restaurant.push.cancelled_title',
            self::ARRIVED => 'restaurant.push.arrived_title',
            self::START => $order->pickup_at !== null ? 'restaurant.push.start_scheduled_title' : 'restaurant.push.start_title',
            default => 'restaurant.push.new_title',
        };
        $total = $order->currency.' '.number_format($order->total / 100, 2, '.', '');
        $body = in_array($type, [self::ARRIVED, self::START], true)
            ? $this->arrival($order, $branchId, $locale)
            : trans_choice('restaurant.push.body', $itemCount, ['count' => $itemCount, 'total' => $total], $locale);

        return new PushMessage([
            'type' => $type,
            'order_code' => $order->code,
            'branch_id' => (string) $branchId,
            'level' => (string) $level,
            'title' => __($titleKey, ['code' => $order->code, 'time' => $this->pickupTime($order, $branchId)], $locale),
            'body' => $body,
        ]);
    }

    /** The pickup time the customer chose, on the branch's clock ("19:30"), or "". */
    private function pickupTime(Order $order, int $branchId): string
    {
        if ($order->pickup_at === null) {
            return '';
        }
        $timezone = Branch::withoutGlobalScopes()->find($branchId)->timezone ?? config('app.timezone');

        return $order->pickup_at->setTimezone($timezone)->format('H:i');
    }

    /** "White Land Cruiser · 123456 · Lane 2": what the window looks for. */
    private function arrival(Order $order, int $branchId, string $locale): string
    {
        $car = is_array($order->vehicle) ? $order->vehicle : [];
        $parts = [trim(($car['color'] ?? '').' '.($car['make'] ?? '')), (string) ($car['plate'] ?? '')];
        if ($order->lane !== null) {
            $branch = Branch::withoutGlobalScopes()->find($branchId);
            $parts[] = $branch?->laneNames($locale)[$order->lane - 1] ?? __('orders.drive_thru.lane', ['number' => $order->lane], $locale);
        }

        return implode(' · ', array_filter($parts, fn (string $p): bool => $p !== ''));
    }
}
