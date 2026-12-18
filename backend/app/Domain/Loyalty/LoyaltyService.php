<?php

namespace App\Domain\Loyalty;

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\Enums\Tier;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Loyalty points: what a cart may redeem, and every movement of a balance.
 *
 * Each movement appends a loyalty_ledger row and updates customers.points
 * (the cached balance) in the same transaction, on a locked customer row,
 * so the balance never drifts from its ledger and never goes below zero.
 *
 * - quote(): how many points a cart may use (no side effects).
 * - redeem(): spend points at checkout (inside the order transaction).
 * - earn(): points for a delivered order, once per order.
 * - reverse(): undo whatever an order still holds (cancellation, refund).
 */
final class LoyaltyService
{
    /**
     * Points for this cart.
     *
     * used = min(requested, balance, floor(subtotal × max_redeem% / point_value)),
     * and 0 below min_redeem_points, for guests or when loyalty is off.
     * Points never pay for more than what other discounts left over.
     */
    public function quote(?Customer $customer, int $companyId, int $brandId, int $subtotal, int $requested, int $otherDiscount = 0): LoyaltyQuote
    {
        $settings = LoyaltySettings::forBrand($companyId, $brandId);
        $balance = $customer === null ? 0 : $customer->points;

        if (! $settings->enabled) {
            return new LoyaltyQuote(false, $balance, $settings->pointValue, 0, 0);
        }

        $cap = min(
            $settings->capFor($subtotal),
            intdiv(max(0, $subtotal - $otherDiscount), $settings->pointValue),
        );
        $max = min($balance, $cap);
        if ($max < $settings->minRedeemPoints) {
            $max = 0;
        }

        $applied = min(max(0, $requested), $max);
        if ($applied < $settings->minRedeemPoints) {
            $applied = 0;
        }

        return new LoyaltyQuote(true, $balance, $settings->pointValue, $max, $applied);
    }

    /**
     * Spend points on a new order. Runs inside the checkout transaction.
     *
     * @throws ValidationException when the balance changed since the quote
     */
    public function redeem(Customer $customer, Order $order, int $points): void
    {
        if ($points <= 0) {
            return;
        }

        DB::transaction(function () use ($customer, $order, $points) {
            $locked = $this->lock($customer);
            if ($locked->points < $points) {
                throw ValidationException::withMessages(['points' => __('customer.loyalty.insufficient')]);
            }

            $this->append($locked, $order->company_id, $order->id, LedgerType::Redeem, -$points, null);
            $customer->setRawAttributes($locked->getAttributes(), true);
        });
    }

    /**
     * Points for a delivered order: floor(subtotal in major units ×
     * points_per_unit), times the customer's tier multiplier (as it stands
     * when the order is delivered). Idempotent: an order earns once.
     */
    public function earn(Order $order): ?LoyaltyEntry
    {
        $settings = LoyaltySettings::forBrand($order->company_id, $order->brand_id);
        $base = $settings->pointsFor($order->subtotal);
        if (! $settings->enabled || $base <= 0) {
            return null;
        }

        return DB::transaction(function () use ($order, $base, $settings) {
            $customer = $this->lock(Customer::query()->findOrFail($order->customer_id));
            $earned = LoyaltyEntry::query()->where('order_id', $order->id)->where('type', LedgerType::Earn)->exists();
            $points = intdiv($base * $settings->multiplierFor(Tier::of($customer->tier)), 100);

            return $earned ? null : $this->append($customer, $order->company_id, $order->id, LedgerType::Earn, $points, null);
        });
    }

    /**
     * Undo what an order still holds: redeemed points come back, earned
     * points go (never below a zero balance). Running it again changes
     * nothing.
     */
    public function reverse(Order $order, string $note): ?LoyaltyEntry
    {
        return DB::transaction(function () use ($order, $note) {
            $customer = $this->lock(Customer::query()->findOrFail($order->customer_id));
            $net = (int) LoyaltyEntry::query()
                ->where('order_id', $order->id)
                ->whereIn('type', [LedgerType::Earn, LedgerType::Redeem, LedgerType::Reversal])
                ->sum('points');

            return $net === 0 ? null : $this->append($customer, $order->company_id, $order->id, LedgerType::Reversal, -$net, $note);
        });
    }

    /**
     * Append one movement. The caller holds the customer's row lock (inside
     * a transaction). A debit larger than the balance is cut to the balance;
     * nothing is written when nothing moves.
     */
    /**
     * @param  array<string, mixed>  $extra  more columns for the row (a partner's id and reference)
     */
    public function append(Customer $customer, int $companyId, ?int $orderId, LedgerType $type, int $points, ?string $note, array $extra = []): ?LoyaltyEntry
    {
        $balance = max(0, $customer->points + $points);
        $moved = $balance - $customer->points;
        if ($moved === 0) {
            return null;
        }

        $customer->forceFill(['points' => $balance])->save();

        return LoyaltyEntry::query()->create([
            'customer_id' => $customer->id,
            'company_id' => $companyId,
            'order_id' => $orderId,
            'type' => $type,
            'points' => $moved,
            'balance_after' => $balance,
            'note' => $note,
            'created_at' => CarbonImmutable::now(),
            ...$extra,
        ]);
    }

    /** The customer's row, locked until the transaction ends. */
    public function lock(Customer $customer): Customer
    {
        return Customer::query()->lockForUpdate()->findOrFail($customer->id);
    }
}
