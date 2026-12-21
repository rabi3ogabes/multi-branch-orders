<?php

namespace App\Domain\Orders\Board;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use App\Domain\Shared\Settings\SettingsService;
use App\Filament\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * One branch's live order board: every order still moving (whatever day it
 * was placed) and every order finished today, each in its status group,
 * with today's numbers and the branch's open or closed state.
 *
 * Groups follow the order's journey: new (waiting to be accepted) →
 * accepted → preparing → ready (at the counter, or waiting for its driver)
 * → out for delivery → delivered, with cancelled, rejected and refunded
 * orders in their own group. An order is late once its promised time has
 * passed, or, while it waits to be accepted, once the branch's managers
 * would be alerted about it. Orders held for their customer (drive-thru
 * "start when I set off", a pickup time) are never late.
 */
final class BranchBoard
{
    /** Status groups, in the order the board shows them. */
    public const GROUPS = [
        'new' => [OrderStatus::Placed, OrderStatus::PendingAcceptance],
        'accepted' => [OrderStatus::Accepted],
        'preparing' => [OrderStatus::Preparing],
        'ready' => [OrderStatus::Ready, OrderStatus::DriverAssigned, OrderStatus::DriverAtBranch],
        'out' => [OrderStatus::PickedUp, OrderStatus::OnTheWay, OrderStatus::Arrived],
        'delivered' => [OrderStatus::Delivered],
        'cancelled' => [OrderStatus::Rejected, OrderStatus::CancelledByCustomer, OrderStatus::CancelledByBranch, OrderStatus::FailedDelivery, OrderStatus::Refunded],
    ];

    /** Groups of orders still moving: the board's columns. */
    public const LIVE = ['new', 'accepted', 'preparing', 'ready', 'out'];

    /** Groups of orders finished today. */
    public const DONE = ['delivered', 'cancelled'];

    /** Order types the board filters by. */
    public const TYPES = ['delivery', 'pickup', 'drive_thru'];

    /** Finished orders kept on the board per group, newest first. */
    private const DONE_LIMIT = 60;

    public function __construct(private readonly SettingsService $settings) {}

    public static function groupOf(OrderStatus $status): string
    {
        foreach (self::GROUPS as $group => $statuses) {
            if (in_array($status, $statuses, true)) {
                return $group;
            }
        }

        return 'cancelled';
    }

    /**
     * The board for [$branch] at [$now], optionally narrowed to one order type.
     */
    public function build(Branch $branch, ?string $type = null, ?CarbonImmutable $now = null): BoardSnapshot
    {
        $now ??= CarbonImmutable::now();
        $midnight = $now->setTimezone($branch->timezone)->startOfDay()->utc();
        $acceptLimit = max(30, (int) $this->settings->get('order.escalate_manager_after_seconds', $branch->settingScope(), 120));

        $orders = Order::withoutGlobalScopes()
            ->select('orders.*')
            ->addSelect(['status_since' => OrderEvent::query()
                ->select('created_at')
                ->whereColumn('order_events.order_id', 'orders.id')
                ->whereColumn('order_events.to_status', 'orders.status')
                ->orderByDesc('id')
                ->limit(1)])
            ->withSum('items as items_count', 'quantity')
            ->where('branch_id', $branch->id)
            ->where(fn (Builder $q) => $q
                ->whereIn('status', array_map(fn (OrderStatus $s): string => $s->value, OrderStatus::active()))
                ->orWhere('created_at', '>=', $midnight)
                ->orWhere('delivered_at', '>=', $midnight)
                ->orWhere('cancelled_at', '>=', $midnight))
            ->orderBy('created_at')
            ->get();

        $groups = array_fill_keys(array_keys(self::GROUPS), []);
        $today = ['orders' => 0, 'revenue' => 0, 'live' => 0, 'waiting' => 0, 'late' => 0, 'delivered' => 0, 'cancelled' => 0, 'accepted' => 0, 'accept_seconds' => 0];

        foreach ($orders as $order) {
            $group = self::groupOf($order->status);
            $final = $order->status->isFinal();
            $since = $this->statusSince($order);
            $late = ! $final && $this->isLate($order, $group, $since, $now, $acceptLimit);

            // Today's numbers count every order, whatever the type filter.
            if ($order->created_at->gte($midnight)) {
                $today['orders']++;
                if ($group !== 'cancelled') {
                    $today['revenue'] += $order->total;
                }
            }
            if (! $final) {
                $today['live']++;
                $today['waiting'] += $group === 'new' ? 1 : 0;
                $today['late'] += $late ? 1 : 0;
            } elseif ($group === 'delivered' && ($order->delivered_at ?? $order->updated_at)->gte($midnight)) {
                $today['delivered']++;
            } elseif ($group === 'cancelled' && ($order->cancelled_at ?? $order->updated_at)->gte($midnight)) {
                $today['cancelled']++;
            }
            if ($order->accepted_at !== null && $order->accepted_at->gte($midnight)) {
                $today['accepted']++;
                $today['accept_seconds'] += max(0, $order->accepted_at->getTimestamp() - ($order->pending_since ?? $order->created_at)->getTimestamp());
            }

            if ($type !== null && $order->type->value !== $type) {
                continue;
            }
            if ($final && ! ($order->delivered_at ?? $order->cancelled_at ?? $order->updated_at)->gte($midnight)) {
                continue;
            }

            $groups[$group][] = $this->card($order, $group, $since, $late, $now, $branch->timezone);
        }

        // Finished orders: newest first, and only the latest few.
        foreach (self::DONE as $group) {
            $groups[$group] = array_slice(array_reverse($groups[$group]), 0, self::DONE_LIMIT);
        }
        // Live orders: the longest in their status first, late ones on top.
        foreach (self::LIVE as $group) {
            usort($groups[$group], fn (array $a, array $b): int => [$b['late'], $b['since_seconds']] <=> [$a['late'], $a['since_seconds']]);
        }

        return new BoardSnapshot(
            groups: $groups,
            ordersToday: $today['orders'],
            revenue: Money::formatIn($today['revenue'], $branch->company->currency),
            live: $today['live'],
            waiting: $today['waiting'],
            late: $today['late'],
            delivered: $today['delivered'],
            cancelled: $today['cancelled'],
            avgAcceptSeconds: $today['accepted'] > 0 ? intdiv($today['accept_seconds'], $today['accepted']) : null,
            state: $this->state($branch, $now),
        );
    }

    /**
     * Where the branch stands right now, as its manager reads it.
     *
     * @return array{key: string, label: string, note: string|null}
     */
    public function state(Branch $branch, CarbonImmutable $now): array
    {
        $local = fn (?CarbonImmutable $at): ?string => $at?->setTimezone($branch->timezone)->format('H:i');
        $status = $branch->effectiveStatus($now);
        $hours = $branch->hours();

        if (! $branch->is_active) {
            return ['key' => 'closed', 'label' => self::say('branch_board.state.inactive'), 'note' => null];
        }
        if ($status === BranchStatus::Paused) {
            return ['key' => 'paused', 'label' => self::say('branch_board.state.paused'), 'note' => $branch->paused_until !== null ? self::say('branch_board.state.until', ['time' => $local($branch->paused_until)]) : null];
        }
        if ($status === BranchStatus::Closed) {
            return ['key' => 'closed', 'label' => self::say('branch_board.state.closed'), 'note' => $branch->paused_until !== null ? self::say('branch_board.state.until', ['time' => $local($branch->paused_until)]) : self::say('branch_board.state.closed_manual')];
        }
        if (! $hours->isOpenAt($now)) {
            $next = $hours->nextOpening($now);

            return ['key' => 'closed', 'label' => self::say('branch_board.state.closed'), 'note' => $next !== null ? self::say('branch_board.state.opens', ['time' => $local($next)]) : null];
        }
        if ($status === BranchStatus::Busy) {
            return ['key' => 'busy', 'label' => self::say('branch_board.state.busy'), 'note' => self::say('branch_board.state.busy_note', ['minutes' => $branch->busy_extra_minutes])];
        }

        return ['key' => 'open', 'label' => self::say('branch_board.state.open'), 'note' => null];
    }

    /** When the order entered its current status. */
    private function statusSince(Order $order): CarbonImmutable
    {
        $raw = $order->getAttribute('status_since');
        if (is_string($raw) && $raw !== '') {
            return CarbonImmutable::instance(Carbon::parse($raw, (string) config('app.timezone')));
        }

        return match ($order->status) {
            OrderStatus::PendingAcceptance => $order->pending_since,
            OrderStatus::Accepted => $order->accepted_at,
            OrderStatus::Ready => $order->ready_actual_at,
            OrderStatus::Arrived => $order->arrived_at,
            OrderStatus::Delivered => $order->delivered_at,
            default => $order->status->isCancellation() ? $order->cancelled_at : null,
        } ?? $order->created_at;
    }

    private function isLate(Order $order, string $group, CarbonImmutable $since, CarbonImmutable $now, int $acceptLimit): bool
    {
        if ($order->isOnHold()) {
            return false;
        }
        if ($group === 'new' && $since->diffInSeconds($now, true) >= $acceptLimit) {
            return true;
        }

        return $order->promised_at !== null && $order->promised_at->lt($now);
    }

    /** @return array<string, mixed> */
    private function card(Order $order, string $group, CarbonImmutable $since, bool $late, CarbonImmutable $now, string $timezone): array
    {
        $seconds = (int) $since->diffInSeconds($now, true);

        return [
            'id' => $order->id,
            'code' => $order->code,
            'group' => $group,
            'status' => $order->status->value,
            'status_label' => $order->statusLabel(),
            'type' => $order->type->value,
            'type_label' => __('branch_board.types.'.$order->type->value),
            'placed' => $order->created_at->setTimezone($timezone)->format('H:i'),
            'items' => (int) $order->getAttribute('items_count'),
            'total' => Money::formatIn($order->total, $order->currency),
            'since' => self::elapsed($seconds),
            'since_seconds' => $seconds,
            'late' => $late,
            'held' => ! $order->status->isFinal() && $order->isOnHold(),
            'promised' => $order->promised_at?->setTimezone($timezone)->format('H:i'),
            'cash' => $order->payment_method->value === 'cash',
            'pickup_at' => $order->type === OrderType::DriveThru ? $order->pickup_at?->setTimezone($timezone)->format('H:i') : null,
        ];
    }

    /**
     * The translation for [$key], always as text: a key that names a group
     * of lines rather than one line reads as the key itself.
     *
     * @param  array<string, mixed>  $replace
     */
    public static function say(string $key, array $replace = []): string
    {
        $text = __($key, $replace);

        return is_string($text) ? $text : $key;
    }

    /** "45 s", "12 min", "1 h 05 min", "2 d". */
    public static function elapsed(int $seconds): string
    {
        return match (true) {
            $seconds < 60 => __('branch_board.elapsed.sec', ['value' => $seconds]),
            $seconds < 3600 => __('branch_board.elapsed.min', ['value' => intdiv($seconds, 60)]),
            $seconds < 86400 => __('branch_board.elapsed.hour', ['hours' => intdiv($seconds, 3600), 'minutes' => str_pad((string) intdiv($seconds % 3600, 60), 2, '0', STR_PAD_LEFT)]),
            default => __('branch_board.elapsed.day', ['value' => intdiv($seconds, 86400)]),
        };
    }
}
