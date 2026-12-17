<?php

namespace App\Domain\Loyalty;

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Orders\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Invite a friend: the friend enters the code on their first order; when
 * that order is delivered both get points (each bonus once).
 */
final class Referrals
{
    public function __construct(private readonly LoyaltyService $loyalty) {}

    /**
     * The referrer behind a code entered at checkout.
     *
     * A code that doesn't exist, or the customer's own code, is an error
     * (422 `referral_code`). A code that can no longer be used (not the
     * first order, already referred) is silently ignored: null.
     *
     * @throws ValidationException
     */
    public function referrerFor(Customer $customer, ?string $code): ?Customer
    {
        $code = Str::upper(trim((string) $code));
        if ($code === '') {
            return null;
        }

        $referrer = Customer::query()->where('referral_code', $code)->first();
        if ($referrer === null || $referrer->id === $customer->id) {
            throw ValidationException::withMessages(['referral_code' => __('customer.referral.invalid')]);
        }

        $firstOrder = $customer->orders_count === 0
            && ! Order::withoutGlobalScopes()->where('customer_id', $customer->id)->exists();

        return $firstOrder && $customer->referred_by === null ? $referrer : null;
    }

    /**
     * A referred customer's order was delivered: the welcome bonus for them
     * and the referral bonus for whoever invited them, once.
     */
    public function payOut(Order $order): void
    {
        $settings = LoyaltySettings::forBrand($order->company_id, $order->brand_id);
        if (! $settings->enabled) {
            return;
        }

        DB::transaction(function () use ($order, $settings) {
            $referee = $this->loyalty->lock(Customer::query()->findOrFail($order->customer_id));
            if ($referee->referred_by === null) {
                return;
            }

            $paid = LoyaltyEntry::query()->where('customer_id', $referee->id)->where('type', LedgerType::WelcomeBonus)->exists();
            if ($paid) {
                return;
            }

            $referrer = Customer::query()->lockForUpdate()->find($referee->referred_by);

            // Write the referee's row even at 0 points: it marks the pair as paid.
            if ($settings->refereePoints > 0) {
                $this->loyalty->append($referee, $order->company_id, $order->id, LedgerType::WelcomeBonus, $settings->refereePoints, null);
            } else {
                LoyaltyEntry::query()->create([
                    'customer_id' => $referee->id, 'company_id' => $order->company_id, 'order_id' => $order->id,
                    'type' => LedgerType::WelcomeBonus, 'points' => 0, 'balance_after' => $referee->points,
                    'note' => null, 'created_at' => now(),
                ]);
            }

            if ($referrer !== null && $settings->referrerPoints > 0) {
                $this->loyalty->append($referrer, $order->company_id, $order->id, LedgerType::ReferralBonus, $settings->referrerPoints, 'referee:'.$referee->id);
            }
        });
    }
}
