<?php

namespace App\Domain\Orders\Board;

use App\Domain\Dispatch\Enums\FailReason;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\TripFlow;
use App\Domain\Notifications\Customer\CustomerOrderMessages;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\TransitionDenied;
use App\Filament\Support\Money;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * A manager sets an order's status by hand from the board: the whole journey
 * is listed, any later step can be picked (nobody pressed "ready", the
 * driver's phone died), and a wrong press in the kitchen can be taken back.
 *
 * Before the change, each step says what comes with it: a message to the
 * customer, cash counted for the driver, other orders leaving on the trip.
 * HQ, brand managers and branch managers only; branch staff keep the
 * kitchen's buttons (OrderMoves).
 */
final class ManualStatus
{
    /** The journey as the panel lists it. Dispatch's own steps count as "ready". */
    private const JOURNEY = [
        OrderStatus::PendingAcceptance, OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Ready,
        OrderStatus::OnTheWay, OrderStatus::Arrived, OrderStatus::Delivered,
    ];

    public function __construct(
        private readonly TripFlow $trips,
        private readonly CustomerOrderMessages $messages,
    ) {}

    /** @return list<string> */
    public static function failReasons(): array
    {
        return array_map(fn (FailReason $r): string => $r->value, FailReason::cases());
    }

    /**
     * What this manager can set, or null when they don't manage the order.
     *
     * @return array{
     *     finished: bool,
     *     steps: list<array{to: string, label: string, state: 'done'|'now'|'ahead', can: bool, back: bool, effects: list<string>, blocked: string|null}>,
     *     end: array{to: string, reasons: list<string>, effects: list<string>}|null,
     * }|null
     */
    public function options(Order $order, ?User $user): ?array
    {
        if ($user === null || ! Gate::forUser($user)->allows('setStatus', $order)) {
            return null;
        }
        $status = $order->status;
        if ($status->isFinal()) {
            return ['finished' => true, 'steps' => [], 'end' => null];
        }

        $trip = $order->trip_id === null ? null : Trip::withoutGlobalScopes()->with('driver.user')->find($order->trip_id);
        $settable = $status->settable($order->isDelivery());
        $steps = [];
        foreach (self::JOURNEY as $step) {
            if ($step->isDeliveryOnly() && ! $order->isDelivery()) {
                continue;
            }
            $can = in_array($step, $settable, true);
            $blocked = $can ? $this->blocker($order, $step, $trip) : null;
            $steps[] = [
                'to' => $step->value,
                'label' => self::label($order, $step),
                'state' => match (true) {
                    $step->step() === $status->step() => 'now',
                    $step->isBefore($status) => 'done',
                    default => 'ahead',
                },
                'can' => $can && $blocked === null,
                'back' => $step->isBefore($status),
                'effects' => $can ? $this->effects($order, $step, $trip) : [],
                'blocked' => $blocked,
            ];
        }

        // The kitchen's own buttons already reject or cancel until a driver has the order.
        $end = match (true) {
            $status->step() >= OrderStatus::OnTheWay->step() => OrderStatus::FailedDelivery,
            in_array($status, [OrderStatus::DriverAssigned, OrderStatus::DriverAtBranch], true) => OrderStatus::CancelledByBranch,
            default => null,
        };

        return [
            'finished' => false,
            'steps' => $steps,
            'end' => $end === null ? null : [
                'to' => $end->value,
                'reasons' => $this->reasons($end) ?? [],
                'effects' => $this->effects($order, $end, $trip),
            ],
        ];
    }

    /**
     * @param  string  $seen  the status the manager was looking at
     *
     * @throws AuthorizationException when the user doesn't manage this order
     * @throws InvalidArgumentException for an unknown status, or a missing reason
     * @throws TransitionDenied when the order has moved on, or can't go there
     */
    public function set(Order $order, User $user, string $seen, string $to, ?string $reason = null, ?int $prepMinutes = null): Order
    {
        if (! Gate::forUser($user)->allows('setStatus', $order)) {
            throw new AuthorizationException;
        }
        $from = OrderStatus::tryFrom($seen);
        $target = OrderStatus::tryFrom($to);
        if ($from === null || $target === null) {
            throw new InvalidArgumentException("Not a status: {$seen}, {$to}");
        }

        $meta = [];
        $reasons = $this->reasons($target);
        if ($reasons !== null) {
            if ($reason === null || ! in_array($reason, $reasons, true)) {
                throw new InvalidArgumentException('A reason from the list is needed.');
            }
            $meta['reason'] = $reason;
        } elseif ($from->step() === 0) {
            $meta['prep_minutes'] = max(1, min(120, $prepMinutes ?? OrderMoves::defaultPrep($order)));
        }

        return $this->trips->setStatus($order, $from, $target, $user, $meta);
    }

    /** The sentence shown once the status is set. */
    public static function doneMessage(Order $order): string
    {
        return BranchBoard::say('branch_board.manual.done', ['code' => $order->code, 'status' => self::label($order, $order->status)]);
    }

    private static function label(Order $order, OrderStatus $status): string
    {
        $key = match (true) {
            $status === OrderStatus::Delivered && ! $order->isDelivery() => 'handed',
            $status->step() === 0 => 'new',
            in_array($status, self::JOURNEY, true) => $status->value,
            default => null,
        };

        return $key === null ? $order->statusLabel($status->value) : BranchBoard::say('branch_board.manual.steps.'.$key);
    }

    /** @return list<string>|null */
    private function reasons(OrderStatus $to): ?array
    {
        return match ($to) {
            OrderStatus::Rejected => OrderMoves::REJECT_REASONS,
            OrderStatus::CancelledByBranch => OrderMoves::CANCEL_REASONS,
            OrderStatus::FailedDelivery => self::failReasons(),
            default => null,
        };
    }

    /** Why this step can't be set yet: another order of the driver's trip is still in the kitchen. */
    private function blocker(Order $order, OrderStatus $to, ?Trip $trip): ?string
    {
        if (! $to->hasLeftBranch() || ! $this->leavesWithDriver($trip)) {
            return null;
        }
        $waiting = array_filter($this->companions($order, $trip), fn (Order $o): bool => $o->status->isBefore(OrderStatus::Ready));

        return $waiting === [] ? null : BranchBoard::say('branch_board.manual.blocked', ['codes' => $this->codes($waiting)]);
    }

    /**
     * What comes with the change, in plain sentences.
     *
     * @return list<string>
     */
    private function effects(Order $order, OrderStatus $to, ?Trip $trip): array
    {
        $say = fn (string $key, array $replace = []): string => BranchBoard::say('branch_board.manual.effects.'.$key, $replace);
        if ($to->isBefore($order->status)) {
            return [$say('back')];
        }

        $driver = $trip?->driver?->user?->name;
        $lines = [];
        if ($this->messages->updateFor($order, $order->status, $to) !== null) {
            $lines[] = $say('customer_told');
        }
        if ($order->isDelivery() && $to->hasLeftBranch() && ! $order->status->hasLeftBranch()) {
            $lines[] = $driver === null ? $say('no_driver') : $say('driver_takes', ['name' => $driver]);
            $together = $this->leavesWithDriver($trip) ? $this->companions($order, $trip) : [];
            if ($together !== []) {
                $lines[] = $say('together', ['codes' => $this->codes($together)]);
            }
        }
        if ($to === OrderStatus::CancelledByBranch && $driver !== null) {
            $lines[] = $say('driver_freed', ['name' => $driver]);
        }
        if ($to === OrderStatus::Delivered && $order->payment_method === PaymentMethod::Cash) {
            $amount = Money::formatIn($order->total, $order->currency);
            $lines[] = $driver === null ? $say('cash', ['amount' => $amount]) : $say('cash_driver', ['amount' => $amount, 'name' => $driver]);
        }
        if ($to->isFinal()) {
            $lines[] = $say('final');
        }

        return $lines;
    }

    /** @phpstan-assert-if-true !null $trip */
    private function leavesWithDriver(?Trip $trip): bool
    {
        return $trip !== null && $trip->driver_id !== null && in_array($trip->status, [TripStatus::Assigned, TripStatus::AtBranch], true);
    }

    /** @return list<Order> the trip's other orders that aren't finished */
    private function companions(Order $order, Trip $trip): array
    {
        return array_values(array_filter(
            $this->trips->orders($trip),
            fn (Order $o): bool => $o->id !== $order->id && ! $o->status->isFinal(),
        ));
    }

    /** @param  array<Order>  $orders */
    private function codes(array $orders): string
    {
        return implode(app()->getLocale() === 'ar' ? '، ' : ', ', array_map(fn (Order $o): string => $o->code, $orders));
    }
}
