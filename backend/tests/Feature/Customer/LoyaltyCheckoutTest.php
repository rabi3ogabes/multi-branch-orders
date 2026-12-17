<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Events\OrderStatusChanged;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->machine = app(OrderStateMachine::class);
    $this->customer = Customer::for($this->kit->customer);

    $this->give = function (Customer $customer, int $points): void {
        app(LoyaltyService::class)->append($customer->refresh(), $this->kit->company->id, null, LedgerType::Adjustment, $points, 'test');
    };
    $this->checkout = fn (array $payload, $user = null) => $this->actingAsApp($user ?? $this->kit->customer, 'customer')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $payload);
    // A pickup order collected at the counter ends as delivered.
    $this->collect = function (string $code): Order {
        $order = Order::query()->where('code', $code)->sole();
        foreach ([OrderStatus::Accepted, OrderStatus::Preparing, OrderStatus::Ready, OrderStatus::Delivered] as $status) {
            if ($order->status->canMoveTo($status)) {
                $this->machine->transition($order, $status, Actor::system());
            }
        }

        return $order->refresh();
    };
    $this->ledger = fn (Customer $customer) => LoyaltyEntry::query()->where('customer_id', $customer->id)
        ->orderBy('id')->get()->map(fn (LoyaltyEntry $e) => [$e->type->value, $e->points, $e->balance_after])->all();
});

it('returns the loyalty block on a quote and includes the points in the totals', function () {
    ($this->give)($this->customer, 1240);

    // 62.00 cart: at most 50% = 31.00 = 620 points.
    $this->actingAsApp($this->kit->customer, 'customer')
        ->postJson('/api/v1/orders/quote', $this->kit->delivery(['points' => 5000]))
        ->assertOk()
        ->assertJsonPath('data.loyalty', [
            'enabled' => true, 'balance' => 1240, 'point_value' => 5, 'max_points' => 620, 'applied_points' => 620, 'discount' => 3100,
        ])
        ->assertJsonPath('data.money.discount', 3100)
        ->assertJsonPath('data.money.total', OrderKit::CART_SUBTOTAL + 700 - 3100);
});

it('ignores points on a guest quote', function () {
    $this->postJson('/api/v1/orders/quote', $this->kit->delivery(['points' => 500]))
        ->assertOk()
        ->assertJsonPath('data.loyalty.balance', 0)
        ->assertJsonPath('data.loyalty.applied_points', 0)
        ->assertJsonPath('data.money.total', OrderKit::CART_SUBTOTAL + 700);
});

it('applies no points below the minimum or when loyalty is off', function () {
    ($this->give)($this->customer, 1240);
    $quote = fn (int $points) => $this->actingAsApp($this->kit->customer, 'customer')
        ->postJson('/api/v1/orders/quote', $this->kit->delivery(['points' => $points]))->assertOk();

    $quote(99)->assertJsonPath('data.loyalty.applied_points', 0)->assertJsonPath('data.money.discount', 0);

    $this->kit->setting('loyalty.enabled', false);
    $quote(500)->assertJsonPath('data.loyalty.enabled', false)->assertJsonPath('data.loyalty.applied_points', 0);
});

it('spends points at checkout in the order transaction', function () {
    ($this->give)($this->customer, 1240);

    $response = ($this->checkout)($this->kit->delivery(['points' => 400]))
        ->assertCreated()
        ->assertJsonPath('data.money.discount', 2000)
        ->assertJsonPath('data.money.total', OrderKit::CART_SUBTOTAL + 700 - 2000)
        ->assertJsonPath('data.points_redeemed', 400)
        ->assertJsonPath('data.points_earned', 0);

    $order = Order::query()->where('code', $response->json('data.code'))->sole();
    expect($order->points_redeemed)->toBe(400)
        ->and($order->points_discount)->toBe(2000)
        ->and($order->discount)->toBe(2000)
        ->and($this->customer->refresh()->points)->toBe(840)
        ->and(($this->ledger)($this->customer))->toBe([['adjustment', 1240, 1240], ['redeem', -400, 840]]);
});

it('gives redeemed points back when the order is cancelled before acceptance', function () {
    ($this->give)($this->customer, 1000);
    $code = ($this->checkout)($this->kit->delivery(['points' => 300]))->assertCreated()->json('data.code');

    $this->postJson("/api/v1/orders/{$code}/cancel")->assertOk();

    expect($this->customer->refresh()->points)->toBe(1000)
        ->and(($this->ledger)($this->customer))->toBe([['adjustment', 1000, 1000], ['redeem', -300, 700], ['reversal', 300, 1000]]);
});

it('earns points once when the order is delivered, and reverses earned and redeemed points on refund', function () {
    ($this->give)($this->customer, 500);
    $code = ($this->checkout)($this->kit->pickup($this->kit->north, ['points' => 200]))->assertCreated()->json('data.code');
    $order = ($this->collect)($code);

    // 62.00 subtotal → 62 points.
    expect($this->customer->refresh()->points)->toBe(500 - 200 + 62);
    $this->getJson("/api/v1/orders/{$code}")->assertJsonPath('data.points_earned', 62)->assertJsonPath('data.points_redeemed', 200);

    // A repeated delivered event changes nothing.
    event(new OrderStatusChanged($order, OrderStatus::Ready, OrderStatus::Delivered, Actor::system()));
    expect(LoyaltyEntry::query()->where('order_id', $order->id)->where('type', 'earn')->count())->toBe(1);

    $this->machine->transition($order, OrderStatus::Refunded, Actor::system());

    expect($this->customer->refresh()->points)->toBe(500)
        // Redeemed −200 and earned +62 are undone together: +138.
        ->and(LoyaltyEntry::query()->where('order_id', $order->id)->where('type', 'reversal')->sole()->points)->toBe(138);
});

it('only spends points the customer still has', function () {
    ($this->give)($this->customer, 150);
    $code = ($this->checkout)($this->kit->delivery(['points' => 150]))->assertCreated()->json('data.code');
    expect(Order::query()->where('code', $code)->value('points_redeemed'))->toBe(150);

    ($this->checkout)($this->kit->delivery(['points' => 150]))->assertCreated()->assertJsonPath('data.points_redeemed', 0);
});

it('refuses to spend points the balance no longer covers', function () {
    ($this->give)($this->customer, 300);
    $order = $this->kit->order($this->kit->north);

    expect(fn () => app(LoyaltyService::class)->redeem($this->customer->refresh(), $order, 301))
        ->toThrow(ValidationException::class);
    expect($this->customer->refresh()->points)->toBe(300);
});

it('sets the referrer on a first order and pays both bonuses once, on delivery', function () {
    $friend = Customer::for($this->kit->otherCustomer);

    $code = ($this->checkout)($this->kit->pickup($this->kit->north, ['referral_code' => strtolower($friend->referral_code)]))
        ->assertCreated()->json('data.code');
    expect($this->customer->refresh()->referred_by)->toBe($friend->id);

    // Nothing is paid before delivery.
    expect(LoyaltyEntry::query()->whereIn('type', ['referral_bonus', 'welcome_bonus'])->count())->toBe(0);

    ($this->collect)($code);
    expect(($this->ledger)($this->customer->refresh()))->toBe([['earn', 62, 62], ['welcome_bonus', 250, 312]])
        ->and(($this->ledger)($friend->refresh()))->toBe([['referral_bonus', 500, 500]]);

    // A second delivered order pays nothing more.
    $second = ($this->checkout)($this->kit->pickup($this->kit->north))->assertCreated()->json('data.code');
    ($this->collect)($second);
    expect(LoyaltyEntry::query()->where('type', 'welcome_bonus')->count())->toBe(1)
        ->and(LoyaltyEntry::query()->where('type', 'referral_bonus')->count())->toBe(1)
        ->and($friend->refresh()->points)->toBe(500);

    $this->actingAsApp($this->kit->otherCustomer, 'customer')->getJson('/api/v1/me/loyalty')
        ->assertOk()
        ->assertJsonPath('data.referral.referees', 1)
        ->assertJsonPath('data.referral.earned_points', 500);
});

it('rejects an unknown referral code and the customer’s own code', function () {
    ($this->checkout)($this->kit->delivery(['referral_code' => 'NOPE123']))
        ->assertUnprocessable()->assertJsonValidationErrors('referral_code');

    ($this->checkout)($this->kit->delivery(['referral_code' => $this->customer->referral_code]))
        ->assertUnprocessable()->assertJsonValidationErrors('referral_code');

    expect(Order::query()->count())->toBe(0);
});

it('silently ignores a referral code after the first order', function () {
    $friend = Customer::for($this->kit->otherCustomer);
    ($this->checkout)($this->kit->delivery())->assertCreated();

    ($this->checkout)($this->kit->delivery(['referral_code' => $friend->referral_code]))->assertCreated();

    expect($this->customer->refresh()->referred_by)->toBeNull();
});
