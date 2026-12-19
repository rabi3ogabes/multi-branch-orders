<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\Role;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Loyalty\Rewards\LoyaltyReward;
use App\Domain\Loyalty\Rewards\RewardKind;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Filament\Resources\LoyaltyRewards\LoyaltyRewardResource;
use App\Filament\Resources\LoyaltyRewards\Pages\ManageLoyaltyRewards;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->customer = Customer::for($this->kit->customer);
    app(LoyaltyService::class)->append($this->customer->refresh(), $this->kit->company->id, null, LedgerType::Adjustment, 1000, 'test');
    $this->reward = fn (array $overrides = []) => LoyaltyReward::query()->create([
        'company_id' => $this->kit->company->id,
        'kind' => RewardKind::Amount, 'value' => 1000,
        'name_en' => 'QAR 10 off', 'name_ar' => 'خصم 10 ريال',
        'points' => 400, 'valid_days' => 30,
        ...$overrides,
    ]);
    $this->api = fn () => $this->actingAsApp($this->kit->customer, 'customer');
});

it('lists the rewards with what the customer can claim', function () {
    ($this->reward)();
    ($this->reward)(['name_en' => 'Big treat', 'points' => 5000]);
    ($this->reward)(['name_en' => 'Switched off', 'is_active' => false]);

    ($this->api)()->getJson('/api/v1/me/rewards')
        ->assertOk()
        ->assertJsonPath('data.balance', 1000)
        ->assertJsonCount(2, 'data.rewards')
        ->assertJsonPath('data.rewards.0.name', 'QAR 10 off')
        ->assertJsonPath('data.rewards.0.can_claim', true)
        ->assertJsonPath('data.rewards.1.can_claim', false)
        ->assertJsonPath('data.codes', []);
});

it('swaps points for a personal code that checkout applies once', function () {
    $reward = ($this->reward)();

    $code = ($this->api)()->postJson("/api/v1/me/rewards/{$reward->id}/claim")
        ->assertCreated()
        ->assertJsonPath('balance', 600)
        ->assertJsonPath('data.status', 'available')
        ->json('data.code');

    $coupon = Coupon::query()->where('code', $code)->sole();
    expect($coupon->customer_id)->toBe($this->customer->id)
        ->and($coupon->max_uses)->toBe(1)
        ->and($reward->refresh()->claimed)->toBe(1);

    ($this->api)()->getJson('/api/v1/me/loyalty')
        ->assertJsonPath('data.ledger.0.type', 'reward_claim')
        ->assertJsonPath('data.ledger.0.points', -400)
        ->assertJsonPath('data.ledger.0.label', 'Reward: QAR 10 off');

    ($this->api)()->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $this->kit->delivery(['coupon_code' => $code, 'payment_method' => 'cash']))
        ->assertCreated()
        ->assertJsonPath('data.money.discount', 1000);

    ($this->api)()->getJson('/api/v1/me/rewards')->assertJsonPath('data.codes.0.status', 'used');

    // Someone else's code is not theirs to use.
    $this->actingAsApp($this->kit->otherCustomer, 'customer')
        ->postJson('/api/v1/orders/quote', $this->kit->delivery(['coupon_code' => $code]))
        ->assertUnprocessable();
});

it('gives the code back when the order is cancelled', function () {
    $code = ($this->api)()->postJson('/api/v1/me/rewards/'.($this->reward)()->id.'/claim')->json('data.code');
    $order = Order::query()->findOrFail(($this->api)()->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $this->kit->delivery(['coupon_code' => $code, 'payment_method' => 'cash']))
        ->assertCreated()->json('data.id'));

    app(OrderStateMachine::class)->transition($order, OrderStatus::CancelledByCustomer, Actor::system());

    ($this->api)()->getJson('/api/v1/me/rewards')->assertJsonPath('data.codes.0.status', 'available');
});

it('refuses a claim without enough points, past its limit or sold out', function () {
    $dear = ($this->reward)(['points' => 1500]);
    ($this->api)()->postJson("/api/v1/me/rewards/{$dear->id}/claim")
        ->assertUnprocessable()->assertJsonValidationErrors(['reward' => 'You need 1,500 points for this reward.']);

    $once = ($this->reward)(['points' => 100, 'per_customer' => 1]);
    ($this->api)()->postJson("/api/v1/me/rewards/{$once->id}/claim")->assertCreated();
    ($this->api)()->postJson("/api/v1/me/rewards/{$once->id}/claim")
        ->assertUnprocessable()->assertJsonValidationErrors(['reward' => 'You have already claimed this reward.']);

    $last = ($this->reward)(['points' => 100, 'stock' => 1]);
    $last->forceFill(['claimed' => 1])->save();
    ($this->api)()->postJson("/api/v1/me/rewards/{$last->id}/claim")
        ->assertUnprocessable()->assertJsonValidationErrors(['reward' => 'This reward is all gone.']);

    expect($this->customer->refresh()->points)->toBe(900);
});

it('makes a free dish a code for that dish alone', function () {
    $reward = ($this->reward)(['kind' => RewardKind::FreeItem, 'value' => 0, 'product_id' => $this->kit->fries->id, 'points' => 200]);
    $code = ($this->api)()->postJson("/api/v1/me/rewards/{$reward->id}/claim")->assertCreated()->json('data.code');

    $coupon = Coupon::query()->where('code', $code)->sole();
    expect($coupon->product_ids)->toBe([$this->kit->fries->id])
        ->and($coupon->value)->toBe(100)
        ->and($coupon->max_discount)->toBe($this->kit->fries->base_price);

    // Two fries in the cart: one is free.
    ($this->api)()->postJson('/api/v1/orders/quote', $this->kit->delivery(['coupon_code' => $code]))
        ->assertOk()->assertJsonPath('data.money.discount', $this->kit->fries->base_price);
});

it('lets HQ add a reward and keeps it from other staff', function () {
    Filament\Facades\Filament::setCurrentPanel('admin');
    $hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
    $this->actingAs($hq);

    Livewire\Livewire::test(ManageLoyaltyRewards::class)
        ->assertOk()
        ->callAction('create', [
            'kind' => 'percent', 'percent' => 20, 'max_discount' => '15.00', 'points' => 800,
            'name_en' => '20% off', 'name_ar' => 'خصم 20٪', 'min_subtotal' => '0', 'valid_days' => 14,
        ])
        ->assertHasNoActionErrors();

    expect(LoyaltyReward::query()->sole())
        ->company_id->toBe($this->kit->company->id)
        ->kind->toBe(RewardKind::Percent)
        ->value->toBe(20)
        ->max_discount->toBe(1500);

    $this->actingAs(User::factory()->staff(Role::BranchManager, $this->kit->company->id)->create()->refresh());
    expect(LoyaltyRewardResource::canViewAny())->toBeFalse();
});
