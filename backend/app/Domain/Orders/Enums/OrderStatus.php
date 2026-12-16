<?php

namespace App\Domain\Orders\Enums;

/**
 * The order lifecycle. Change it only through OrderStateMachine.
 *
 * placed → pending_acceptance → accepted → preparing → ready
 *   → driver_assigned → driver_at_branch → picked_up → on_the_way → arrived → delivered
 * Pickup orders go ready → delivered (collected at the counter).
 * Side exits: rejected | cancelled_by_customer | cancelled_by_branch | failed_delivery | refunded
 */
enum OrderStatus: string
{
    case Placed = 'placed';
    case PendingAcceptance = 'pending_acceptance';
    case Accepted = 'accepted';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case DriverAssigned = 'driver_assigned';
    case DriverAtBranch = 'driver_at_branch';
    case PickedUp = 'picked_up';
    case OnTheWay = 'on_the_way';
    case Arrived = 'arrived';
    case Delivered = 'delivered';
    case Rejected = 'rejected';
    case CancelledByCustomer = 'cancelled_by_customer';
    case CancelledByBranch = 'cancelled_by_branch';
    case FailedDelivery = 'failed_delivery';
    case Refunded = 'refunded';

    /**
     * Where each status may go next.
     *
     * @return list<self>
     */
    public function next(): array
    {
        return match ($this) {
            self::Placed => [self::PendingAcceptance, self::Accepted, self::Rejected, self::CancelledByCustomer],
            self::PendingAcceptance => [self::Accepted, self::Rejected, self::CancelledByCustomer, self::CancelledByBranch],
            self::Accepted => [self::Preparing, self::CancelledByBranch],
            self::Preparing => [self::Ready, self::CancelledByBranch],
            self::Ready => [self::DriverAssigned, self::Delivered, self::CancelledByBranch],
            self::DriverAssigned => [self::DriverAtBranch, self::Ready],
            self::DriverAtBranch => [self::PickedUp, self::Ready],
            self::PickedUp => [self::OnTheWay],
            self::OnTheWay => [self::Arrived, self::FailedDelivery],
            self::Arrived => [self::Delivered, self::FailedDelivery],
            self::Delivered, self::Rejected, self::CancelledByCustomer, self::CancelledByBranch, self::FailedDelivery => [self::Refunded],
            self::Refunded => [],
        };
    }

    public function canMoveTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }

    /** Statuses only a delivery order passes through. */
    public function isDeliveryOnly(): bool
    {
        return in_array($this, [
            self::DriverAssigned, self::DriverAtBranch, self::PickedUp,
            self::OnTheWay, self::Arrived, self::FailedDelivery,
        ], true);
    }

    /** The order is finished, one way or another. */
    public function isFinal(): bool
    {
        return in_array($this, [
            self::Delivered, self::Rejected, self::CancelledByCustomer,
            self::CancelledByBranch, self::FailedDelivery, self::Refunded,
        ], true);
    }

    public function isCancellation(): bool
    {
        return in_array($this, [self::Rejected, self::CancelledByCustomer, self::CancelledByBranch], true);
    }

    /**
     * Orders that count against a branch's kitchen capacity.
     *
     * @return list<self>
     */
    public static function kitchenLoad(): array
    {
        return [self::PendingAcceptance, self::Accepted, self::Preparing];
    }

    /**
     * Not finished yet (for "my active orders").
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return array_values(array_filter(self::cases(), fn (self $s) => ! $s->isFinal()));
    }

    /**
     * What the customer sees, in their language.
     */
    public function label(?string $locale = null): string
    {
        return __('orders.status.'.$this->value, [], $locale);
    }
}
