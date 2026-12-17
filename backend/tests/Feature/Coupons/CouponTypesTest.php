<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Coupons;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Orders\Enums\CouponType;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-20 12:00:00');
    $this->kit = OrderKit::build();
    $this->coupon = fn (array $attrs) => Coupon::query()->create([
        'company_id' => $this->kit->company->id, 'code' => 'CODE', 'type' => CouponType::Percent, 'value' => 0, ...$attrs,
    ]);
    $this->quote = fn (array $over = []) => $this->actingAsApp($this->kit->customer, 'customer')
        ->postJson('/api/v1/orders/quote', $this->kit->delivery(['coupon_code' => 'CODE', ...$over]));
    $this->checkout = fn (array $over = []) => $this->actingAsApp($this->kit->customer, 'customer')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $this->kit->delivery(['coupon_code' => 'CODE', ...$over]));
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('waives the delivery fee with a free-delivery code and counts the fee as the saving', function () {
    ($this->coupon)(['type' => CouponType::FreeDelivery]);

    ($this->quote)()->assertOk()
        ->assertJsonPath('data.money.delivery_fee', 0)
        ->assertJsonPath('data.money.discount', 0)
        ->assertJsonPath('data.money.total', OrderKit::CART_SUBTOTAL)
        ->assertJsonPath('data.coupon', ['code' => 'CODE', 'type' => 'free_delivery'])
        ->assertJsonPath('data.free_delivery', 'coupon');

    $response = ($this->checkout)()->assertCreated()->assertJsonPath('data.money.total', OrderKit::CART_SUBTOTAL);
    $order = Order::query()->where('code', $response->json('data.code'))->sole();
    expect($order->delivery_fee)->toBe(0)
        ->and(Coupon::query()->sole()->redemptions()->sole()->amount)->toBe(700);
});

it('caps a free-delivery code at its maximum and refuses it for pickup', function () {
    ($this->coupon)(['type' => CouponType::FreeDelivery, 'max_discount' => 500]);
    ($this->quote)()->assertOk()->assertJsonPath('data.money.delivery_fee', 200);

    $this->actingAsApp($this->kit->customer, 'customer')
        ->postJson('/api/v1/orders/quote', $this->kit->pickup($this->kit->north, ['coupon_code' => 'CODE']))
        ->assertUnprocessable()->assertJsonPath('errors.coupon_code.0', __('orders.coupon.delivery_only', [], 'en'));
});

it('gives the cheapest qualifying item free with buy-one-get-one', function () {
    ($this->coupon)(['type' => CouponType::Bogo]);
    // Burger 38.00 and two fries at 12.00: a fries is free.
    ($this->quote)()->assertOk()->assertJsonPath('data.money.discount', 1200)
        ->assertJsonPath('data.coupon.type', 'bogo');

    // Only burgers qualify: one burger is not enough.
    Coupon::query()->update(['product_ids' => json_encode([$this->kit->burger->id])]);
    ($this->quote)()->assertUnprocessable()->assertJsonPath('errors.coupon_code.0', __('orders.coupon.bogo_needs_two', [], 'en'));

    $two = [['product_id' => $this->kit->burger->id, 'quantity' => 2, 'option_ids' => [$this->kit->options['regular']->id]]];
    ($this->quote)(['items' => $two])->assertOk()->assertJsonPath('data.money.discount', 3000);
});

it('limits a percent code to some categories or products', function () {
    ($this->coupon)(['value' => 50, 'product_ids' => [$this->kit->fries->id]]);
    ($this->quote)()->assertOk()->assertJsonPath('data.money.discount', 1200); // half of 24.00

    Coupon::query()->update(['product_ids' => null, 'category_ids' => json_encode([$this->kit->burger->category_id])]);
    ($this->quote)()->assertOk()->assertJsonPath('data.money.discount', 3100);

    Coupon::query()->update(['category_ids' => json_encode([999999])]);
    ($this->quote)()->assertUnprocessable()->assertJsonPath('errors.coupon_code.0', __('orders.coupon.no_items', [], 'en'));
});

it('limits a code to one branch', function () {
    ($this->coupon)(['value' => 10, 'brand_id' => $this->kit->brand->id, 'branch_id' => $this->kit->south->id]);

    ($this->quote)()->assertUnprocessable()->assertJsonPath('errors.coupon_code.0', __('orders.coupon.wrong_branch', [], 'en'));
    $this->actingAsApp($this->kit->customer, 'customer')
        ->postJson('/api/v1/orders/quote', $this->kit->pickup($this->kit->south, ['coupon_code' => 'CODE']))
        ->assertOk()->assertJsonPath('data.money.discount', 620);
});

it('keeps a first-order code for new customers', function () {
    ($this->coupon)(['value' => 10, 'first_order_only' => true]);

    $this->postJson('/api/v1/orders/quote', $this->kit->delivery(['coupon_code' => 'CODE']))
        ->assertUnprocessable()->assertJsonPath('errors.coupon_code.0', __('orders.coupon.sign_in', [], 'en'));
    ($this->quote)()->assertOk();

    $this->kit->order($this->kit->north);
    ($this->quote)()->assertUnprocessable()->assertJsonPath('errors.coupon_code.0', __('orders.coupon.first_order_only', [], 'en'));
});

it('issues a personal single-use voucher', function () {
    $customer = Customer::for($this->kit->customer);
    $this->kit->order($this->kit->north);

    $coupon = app(Coupons::class)->issuePersonal($customer, new CouponSpec('percent', 15, maxDiscount: 2000, minSubtotal: 3000, validDays: 7), 'win_back', $this->kit->brand->id);

    expect($coupon->code)->toStartWith('WINBACK-')
        ->and($coupon->company_id)->toBe($this->kit->company->id)
        ->and($coupon->customer_id)->toBe($customer->id)
        ->and($coupon->brand_id)->toBe($this->kit->brand->id)
        ->and($coupon->value)->toBe(15)
        ->and($coupon->max_discount)->toBe(2000)
        ->and($coupon->min_subtotal)->toBe(3000)
        ->and($coupon->max_uses)->toBe(1)
        ->and($coupon->max_uses_per_customer)->toBe(1)
        ->and($coupon->reason)->toBe('win_back')
        ->and($coupon->expires_at?->toDateTimeString())->toBe('2026-12-27 23:59:59');

    $free = app(Coupons::class)->issuePersonal($customer, new CouponSpec('free_delivery', 40), 'moment');
    expect($free->value)->toBe(0)->and($free->type)->toBe(CouponType::FreeDelivery);

    expect(fn () => app(Coupons::class)->issuePersonal($customer, new CouponSpec('cashback', 5), 'x'))->toThrow(InvalidArgumentException::class);
});
