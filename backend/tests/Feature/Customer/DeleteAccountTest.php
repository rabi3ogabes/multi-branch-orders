<?php

use App\Domain\Customers\AccountDeletion;
use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
});

it('deletes the account: personal data and sign-in go, the order stays anonymous', function () {
    $user = $this->kit->customer;
    $phone = $user->phone;
    $customer = Customer::for($user);
    $customer->forceFill(['birthday' => '1994-03-08', 'wa_opt_in' => true, 'push_opt_in' => true])->save();
    $order = $this->kit->order($this->kit->north);
    Order::withoutGlobalScopes()->whereKey($order->id)->update(['status' => OrderStatus::Delivered->value]);
    DB::table('devices')->insert(['user_id' => $user->id, 'fcm_token' => 'fcm-1', 'platform' => 'android', 'app' => 'customer', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('addresses')->insert(['customer_id' => $customer->id, 'label' => 'Home', 'lat' => 25.3, 'lng' => 51.5, 'created_at' => now(), 'updated_at' => now()]);
    $user->createToken('second-phone', ['app:customer']);

    $this->actingAsApp($user, 'customer')->deleteJson('/api/v1/me')->assertNoContent();

    $user->refresh();
    expect($user->name)->toBe(AccountDeletion::ANONYMOUS_NAME)
        ->and($user->phone)->toBeNull()
        ->and($user->email)->toBeNull()
        ->and($user->is_active)->toBeFalse()
        ->and($user->tokens()->count())->toBe(0)
        ->and(DB::table('devices')->where('user_id', $user->id)->count())->toBe(0)
        ->and(DB::table('addresses')->where('customer_id', $customer->id)->count())->toBe(0)
        ->and(Order::withoutGlobalScopes()->whereKey($order->id)->exists())->toBeTrue();

    $customer->refresh();
    expect($customer->birthday)->toBeNull()
        ->and($customer->wa_opt_in)->toBeFalse()
        ->and($customer->push_opt_in)->toBeFalse();

    // The number is free to sign up again as a brand-new customer.
    expect(User::query()->where('phone', $phone)->exists())->toBeFalse();
});

it('refuses while an order is still in progress', function () {
    $this->kit->order($this->kit->north, ['status' => OrderStatus::Preparing->value]);

    $this->actingAsApp($this->kit->customer, 'customer')
        ->deleteJson('/api/v1/me')
        ->assertStatus(409)
        ->assertJsonPath('errors.account.0', __('customer.account.active_order'));

    expect($this->kit->customer->refresh()->phone)->not->toBeNull();
});

it('is for the signed-in customer app only', function () {
    $this->deleteJson('/api/v1/me')->assertUnauthorized();
    $this->actingAsApp($this->kit->northStaff, 'restaurant')->deleteJson('/api/v1/me')->assertForbidden();

    expect($this->kit->northStaff->refresh()->is_active)->toBeTrue();
});
