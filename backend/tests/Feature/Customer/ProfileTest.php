<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\LoyaltyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
});

it('updates only the profile fields sent and answers like GET /me', function () {
    $this->actingAsApp($this->kit->customer, 'customer')
        ->patchJson('/api/v1/me', ['name' => 'Sara Al-Mutairi', 'locale' => 'en', 'push_opt_in' => false, 'birthday' => '1994-03-08'])
        ->assertOk()
        ->assertJsonPath('data.id', $this->kit->customer->id)
        ->assertJsonPath('data.name', 'Sara Al-Mutairi')
        ->assertJsonPath('data.locale', 'en')
        ->assertJsonPath('data.type', 'customer')
        ->assertJsonPath('data.push_opt_in', false)
        ->assertJsonPath('data.wa_opt_in', false)
        ->assertJsonPath('data.birthday', '1994-03-08')
        ->assertJsonPath('data.orders_count', 0);

    $this->patchJson('/api/v1/me', ['wa_opt_in' => true])->assertOk()
        ->assertJsonPath('data.name', 'Sara Al-Mutairi')
        ->assertJsonPath('data.wa_opt_in', true)
        ->assertJsonPath('data.push_opt_in', false);

    $customer = Customer::for($this->kit->customer);
    expect($customer->wa_opt_in)->toBeTrue()
        ->and($customer->birthday?->format('Y-m-d'))->toBe('1994-03-08')
        ->and($this->kit->customer->refresh()->locale)->toBe('en');

    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.referral_code', $customer->referral_code);
});

it('validates the profile and is for the customer app only', function () {
    $this->actingAsApp($this->kit->customer, 'customer')
        ->patchJson('/api/v1/me', ['locale' => 'fr', 'birthday' => '2999-01-01', 'name' => 'S'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['locale', 'birthday', 'name']);

    $this->actingAsApp($this->kit->northStaff, 'restaurant')->patchJson('/api/v1/me', ['name' => 'Nope'])->assertForbidden();
    $this->getJson('/api/v1/me')->assertOk()->assertJsonMissingPath('data.push_opt_in')->assertJsonMissingPath('data.points');
});

it('shows the wallet: balance, value, referral and the last 50 movements', function () {
    $customer = Customer::for($this->kit->customer);
    $loyalty = app(LoyaltyService::class);
    $order = $this->kit->order($this->kit->north);
    for ($i = 0; $i < 54; $i++) {
        $loyalty->append($customer->refresh(), $this->kit->company->id, $i === 53 ? $order->id : null, $i === 53 ? LedgerType::Earn : LedgerType::Adjustment, 20, null);
    }

    $this->actingAsApp($this->kit->customer, 'customer')->getJson('/api/v1/me/loyalty')
        ->assertOk()
        ->assertJsonPath('data.balance', 1080)
        ->assertJsonPath('data.value', 5400)
        ->assertJsonPath('data.currency', 'SAR')
        ->assertJsonPath('data.point_value', 5)
        ->assertJsonPath('data.points_per_unit', 1)
        ->assertJsonPath('data.referral.code', $customer->referral_code)
        ->assertJsonPath('data.referral.url', config('app.url').'/?ref='.$customer->referral_code)
        ->assertJsonPath('data.referral.referees', 0)
        ->assertJsonPath('data.referral.referrer_points', 500)
        ->assertJsonPath('data.referral.referee_points', 250)
        ->assertJsonCount(50, 'data.ledger')
        ->assertJsonPath('data.ledger.0.type', 'earn')
        ->assertJsonPath('data.ledger.0.order_code', $order->code)
        ->assertJsonPath('data.ledger.0.balance_after', 1080)
        ->assertJsonPath('data.ledger.1.order_code', null);

    $this->actingAsApp($this->kit->customer, 'driver')->getJson('/api/v1/me/loyalty')->assertForbidden();
});
