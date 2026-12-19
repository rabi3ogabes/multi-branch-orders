<?php

namespace App\Domain\Customers;

use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A customer deletes their account (App Store 5.1.1(v), Google Play account
 * deletion policy).
 *
 * Everything that identifies or reaches the person goes: name, phone, email,
 * password, sign-in tokens, devices and push topics, saved addresses, carts,
 * the WhatsApp contact and link tokens, birthday and every opt-in. Orders stay
 * as the business's accounting record, tied to an anonymous profile that can
 * never sign in again; the phone number is free to sign up afresh.
 *
 * Refused while an order is still in progress, so a kitchen never cooks for an
 * account that no longer exists.
 */
final class AccountDeletion
{
    public const ANONYMOUS_NAME = 'Deleted customer';

    public function hasActiveOrder(User $user): bool
    {
        $customer = Customer::query()->where('user_id', $user->id)->first();

        return $customer !== null && Order::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->whereIn('status', array_map(fn (OrderStatus $s) => $s->value, OrderStatus::active()))
            ->exists();
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user): void {
            $customer = Customer::query()->where('user_id', $user->id)->lockForUpdate()->first();

            $user->tokens()->delete();
            DB::table('devices')->where('user_id', $user->id)->delete();
            DB::table('whatsapp_link_tokens')->where('user_id', $user->id)->delete();
            DB::table('whatsapp_contacts')
                ->where('user_id', $user->id)
                ->when($user->phone !== null, fn ($q) => $q->orWhere('phone', $user->phone))
                ->delete();

            if ($customer !== null) {
                DB::table('addresses')->where('customer_id', $customer->id)->delete();
                DB::table('customer_vehicles')->where('customer_id', $customer->id)->delete();
                DB::table('cart_snapshots')->where('customer_id', $customer->id)->delete();
                $customer->forceFill([
                    'birthday' => null,
                    'wa_opt_in' => false,
                    'push_opt_in' => false,
                    'wa_order_updates' => false,
                    'email_order_updates' => false,
                    'push_marketing' => false,
                ])->save();
            }

            $user->syncRoles([]);
            $user->forceFill([
                'name' => self::ANONYMOUS_NAME,
                'phone' => null,
                'email' => null,
                'password' => null,
                'phone_verified_at' => null,
                'email_verified_at' => null,
                'remember_token' => null,
                'is_active' => false,
            ])->save();
        });
    }
}
