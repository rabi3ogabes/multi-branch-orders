<?php

namespace App\Domain\Orders\Board;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Domain\Orders\TransitionDenied;
use App\Http\Requests\Api\V1\UpdateOrderStatusRequest;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * What the branch board lets staff do with an order, and doing it: accept
 * (with the kitchen's prep time) or reject a new order, move it on a step
 * (start preparing, mark ready, hand over), or cancel it with a reason.
 *
 * The same rules as the restaurant app: the order's lifecycle decides the
 * step, the "operate" policy decides who, and every move is recorded with
 * the person who made it.
 */
final class OrderMoves
{
    /** Reasons a kitchen gives when it turns a new order down. */
    public const REJECT_REASONS = ['out_of_stock', 'too_busy', 'closing_soon', 'item_issue', 'other'];

    /** Reasons a branch gives when it cancels an order it had accepted. */
    public const CANCEL_REASONS = ['out_of_stock', 'too_busy', 'closed', 'customer_unreachable', 'other'];

    /** Prep times offered on accept, in minutes. */
    public const PREP_CHOICES = [10, 15, 20, 25, 30, 45, 60];

    /** The one step forward a kitchen takes from each status. */
    private const FORWARD = [
        'accepted' => 'preparing',
        'preparing' => 'ready',
        'ready' => 'delivered',
    ];

    public function __construct(private readonly OrderStateMachine $machine) {}

    /**
     * The buttons for this order and viewer.
     *
     * @return array{
     *     can: bool,
     *     accept: array{default: int, choices: list<int>}|null,
     *     reject: list<string>|null,
     *     next: array{to: string, label: string, icon: string}|null,
     *     cancel: list<string>|null,
     *     waiting: string|null,
     * }
     */
    public function options(Order $order, ?User $user): array
    {
        $none = ['can' => false, 'accept' => null, 'reject' => null, 'next' => null, 'cancel' => null, 'waiting' => null];
        if ($user === null || ! Gate::forUser($user)->allows('operate', $order)) {
            return $none;
        }

        $status = $order->status;
        $options = [...$none, 'can' => true];

        if ($this->allowed($order, OrderStatus::Accepted)) {
            $options['accept'] = ['default' => self::defaultPrep($order), 'choices' => self::PREP_CHOICES];
        }
        if ($this->allowed($order, OrderStatus::Rejected)) {
            $options['reject'] = self::REJECT_REASONS;
        }

        $forward = self::FORWARD[$status->value] ?? null;
        if ($forward !== null && $this->allowed($order, OrderStatus::from($forward))) {
            $options['next'] = $this->nextButton($order, OrderStatus::from($forward));
        }

        // A new order is turned down (rejected), not cancelled.
        if ($options['reject'] === null && $this->allowed($order, OrderStatus::CancelledByBranch)) {
            $options['cancel'] = self::CANCEL_REASONS;
        }

        $options['waiting'] = match (true) {
            $status === OrderStatus::Ready && $order->isDelivery() => BranchBoard::say('branch_board.actions.waiting.driver'),
            $status === OrderStatus::DriverAssigned => BranchBoard::say('branch_board.actions.waiting.driver_coming'),
            $status === OrderStatus::DriverAtBranch => BranchBoard::say('branch_board.actions.waiting.driver_here'),
            in_array($status, [OrderStatus::PickedUp, OrderStatus::OnTheWay, OrderStatus::Arrived], true) => BranchBoard::say('branch_board.actions.waiting.on_the_road'),
            default => null,
        };

        return $options;
    }

    /**
     * Moves the order and records who did it.
     *
     * @throws AuthorizationException when the user may not run this order
     * @throws InvalidArgumentException for a status, reason or prep time the board doesn't offer
     * @throws TransitionDenied when the order has already moved on
     */
    public function move(Order $order, User $user, string $to, ?string $reason = null, ?int $prepMinutes = null): Order
    {
        if (! Gate::forUser($user)->allows('operate', $order)) {
            throw new AuthorizationException;
        }

        $status = OrderStatus::tryFrom($to);
        if ($status === null || ! in_array($status, UpdateOrderStatusRequest::staffStatuses(), true)) {
            throw new InvalidArgumentException("Not a status staff set: {$to}");
        }

        $meta = [];
        if ($status === OrderStatus::Accepted) {
            if ($prepMinutes === null || $prepMinutes < 1 || $prepMinutes > 120) {
                throw new InvalidArgumentException('Prep time must be 1 to 120 minutes.');
            }
            $meta['prep_minutes'] = $prepMinutes;
        }

        $reasons = match ($status) {
            OrderStatus::Rejected => self::REJECT_REASONS,
            OrderStatus::CancelledByBranch => self::CANCEL_REASONS,
            default => null,
        };
        if ($reasons !== null) {
            if ($reason === null || ! in_array($reason, $reasons, true)) {
                throw new InvalidArgumentException('A reason from the list is needed.');
            }
            $meta['reason'] = $reason;
        }

        return $this->machine->transition($order, $status, Actor::staff($user), $meta);
    }

    /** The sentence shown once a move went through. */
    public static function doneMessage(Order $order, string $to): string
    {
        $key = match (true) {
            $to === OrderStatus::Delivered->value && $order->type->value === 'drive_thru' => 'handed_window',
            $to === OrderStatus::Delivered->value => 'handed',
            default => $to,
        };

        return BranchBoard::say('branch_board.actions.done.'.$key, ['code' => $order->code]);
    }

    private function allowed(Order $order, OrderStatus $to): bool
    {
        return in_array($to, UpdateOrderStatusRequest::staffStatuses(), true)
            && $this->machine->canTransition($order, $to);
    }

    /** @return array{to: string, label: string, icon: string} */
    private function nextButton(Order $order, OrderStatus $to): array
    {
        [$key, $icon] = match ($to) {
            OrderStatus::Preparing => ['start', 'heroicon-m-fire'],
            OrderStatus::Ready => ['ready', 'heroicon-m-bell-alert'],
            default => [$order->type->value === 'drive_thru' ? 'hand_window' : 'hand', 'heroicon-m-hand-raised'],
        };

        return ['to' => $to->value, 'label' => BranchBoard::say('branch_board.actions.next.'.$key), 'icon' => $icon];
    }

    /** The prediction, rounded to the nearest offered choice. */
    public static function defaultPrep(Order $order): int
    {
        $predicted = max(1, (int) $order->predicted_prep_min);
        $best = self::PREP_CHOICES[0];
        foreach (self::PREP_CHOICES as $choice) {
            if (abs($choice - $predicted) < abs($best - $predicted)) {
                $best = $choice;
            }
        }

        return $best;
    }
}
