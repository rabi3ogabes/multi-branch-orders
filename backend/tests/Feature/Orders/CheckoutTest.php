<?php

use App\Domain\Customers\Models\Address;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Orders\Enums\CouponType;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Payments\Payments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->checkout = fn (array $payload, ?string $key = null, $user = null) => $this->actingAsApp($user ?? $this->kit->customer, 'customer')
        ->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())
        ->postJson('/api/v1/orders', $payload);
});

it('quotes a cart without an account', function () {
    $this->postJson('/api/v1/orders/quote', $this->kit->delivery())
        ->assertOk()
        ->assertJsonPath('data.branch.id', $this->kit->north->id)
        ->assertJsonPath('data.money.subtotal', OrderKit::CART_SUBTOTAL)
        ->assertJsonPath('data.money.delivery_fee', 700)
        ->assertJsonPath('data.money.total', OrderKit::CART_SUBTOTAL + 700)
        ->assertJsonPath('data.items.0.unit_price', 3800)
        ->assertJsonStructure(['data' => ['prep_minutes', 'eta_minutes', 'eta_at', 'distance_km']]);
});

it('explains an unavailable quote in the customer’s language', function () {
    $this->withHeader('Accept-Language', 'ar')
        ->postJson('/api/v1/orders/quote', $this->kit->delivery(OrderKit::FAR))
        ->assertUnprocessable()
        ->assertJsonPath('reason', 'outside_zone')
        ->assertJsonPath('message', 'لا نوصّل إلى هذا العنوان حاليًا.');
});

it('places a delivery order with an item and option snapshot and an audit trail', function () {
    $response = ($this->checkout)($this->kit->delivery(['notes' => 'Ring twice', 'address' => ['label' => 'Home', 'building' => '12']]))
        ->assertCreated()
        ->assertHeader('Idempotent-Replayed', 'false')
        ->assertJsonPath('data.status', 'pending_acceptance')
        ->assertJsonPath('data.status_label', 'Waiting for the restaurant')
        ->assertJsonPath('data.can_cancel', true)
        ->assertJsonPath('data.money.total', OrderKit::CART_SUBTOTAL + 700)
        ->assertJsonPath('data.delivery.address.building', '12')
        ->assertJsonPath('data.items.0.options.0.group', 'Size')
        ->assertJsonPath('data.items.0.options.0.name', 'Large')
        ->assertJsonPath('data.timeline.0.status', 'placed')
        ->assertJsonPath('data.timeline.1.status', 'pending_acceptance');

    expect($response->json('data.delivery.code'))->toMatch('/^\d{4}$/');

    $order = Order::query()->where('code', $response->json('data.code'))->sole();
    expect($order->branch_id)->toBe($this->kit->north->id)
        ->and($order->pending_since)->not->toBeNull()
        ->and($order->items()->count())->toBe(2)
        ->and($order->events()->pluck('to_status')->all())->toBe(['placed', 'pending_acceptance']);

    // Later menu edits don't rewrite history.
    $this->kit->burger->update(['name_en' => 'Renamed', 'base_price' => 9999]);
    $this->kit->options['large']->update(['name_en' => 'Huge']);
    $this->getJson('/api/v1/orders/'.$order->code)
        ->assertJsonPath('data.items.0.name', 'Classic Burger')
        ->assertJsonPath('data.items.0.unit_price', 3800)
        ->assertJsonPath('data.items.0.options.0.name', 'Large');
});

it('returns the same order when a checkout is retried with the same key', function () {
    $key = (string) Str::uuid();
    $first = ($this->checkout)($this->kit->delivery(), $key)->assertCreated();

    ($this->checkout)($this->kit->delivery(), $key)
        ->assertOk()
        ->assertHeader('Idempotent-Replayed', 'true')
        ->assertJsonPath('data.code', $first->json('data.code'));

    expect(Order::query()->count())->toBe(1);
});

it('refuses a reused key with a different cart', function () {
    $key = (string) Str::uuid();
    ($this->checkout)($this->kit->delivery(), $key)->assertCreated();

    ($this->checkout)($this->kit->delivery(['notes' => 'changed']), $key)
        ->assertStatus(409)
        ->assertJsonPath('message', 'This request was already sent with different details.');
});

it('requires a customer token and an idempotency key', function () {
    $this->postJson('/api/v1/orders', $this->kit->delivery())->assertUnauthorized();

    $this->actingAsApp($this->kit->northStaff, 'restaurant')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $this->kit->delivery())
        ->assertForbidden();

    $this->flushHeaders()
        ->actingAsApp($this->kit->customer, 'customer')
        ->postJson('/api/v1/orders', $this->kit->delivery())
        ->assertUnprocessable()
        ->assertJsonValidationErrors('idempotency_key');
});

it('sends auto-accepted orders straight to the kitchen with a prep prediction', function () {
    $this->kit->north->update(['auto_accept' => true]);

    $response = ($this->checkout)($this->kit->delivery())->assertCreated()->assertJsonPath('data.status', 'accepted');
    $order = Order::query()->where('code', $response->json('data.code'))->sole();

    // Slowest item 10 + 0.5 × fries 5 + 0.25 × 5 for the second fries → 14 min.
    expect($order->predicted_prep_min)->toBe(14)
        ->and($order->accepted_at)->not->toBeNull()
        ->and($order->ready_at?->equalTo($order->accepted_at->addMinutes(14)))->toBeTrue()
        ->and($order->events()->pluck('to_status')->all())->toBe(['placed', 'accepted'])
        ->and($order->events()->get()->last()?->meta)->toBe(['auto' => true]);
});

it('applies a coupon, counts it, and gives it back when the order is cancelled', function () {
    $coupon = Coupon::query()->create([
        'company_id' => $this->kit->company->id, 'code' => 'WELCOME20', 'type' => CouponType::Percent,
        'value' => 20, 'max_discount' => 1000, 'max_uses' => 100,
    ]);

    $this->postJson('/api/v1/orders/quote', $this->kit->delivery(['coupon_code' => 'welcome20']))
        ->assertOk()->assertJsonPath('data.money.discount', 1000);

    $response = ($this->checkout)($this->kit->delivery(['coupon_code' => 'WELCOME20']))
        ->assertCreated()
        ->assertJsonPath('data.money.discount', 1000)
        ->assertJsonPath('data.money.total', OrderKit::CART_SUBTOTAL + 700 - 1000);
    expect($coupon->refresh()->uses)->toBe(1);

    ($this->checkout)($this->kit->delivery(['coupon_code' => 'WELCOME20']))
        ->assertUnprocessable()
        ->assertJsonPath('errors.coupon_code.0', 'You’ve already used this code.');

    $this->postJson('/api/v1/orders/'.$response->json('data.code').'/cancel')->assertOk();
    expect($coupon->refresh()->uses)->toBe(0);
});

it('checks coupon rules', function (array $coupon, string $message) {
    Coupon::query()->create([
        'company_id' => $this->kit->company->id, 'code' => 'RULES', 'type' => CouponType::Fixed, 'value' => 500, ...$coupon,
    ]);

    $this->postJson('/api/v1/orders/quote', $this->kit->delivery(['coupon_code' => 'RULES']))
        ->assertUnprocessable()
        ->assertJsonPath('errors.coupon_code.0', $message);
})->with([
    'expired' => [['expires_at' => now()->subDay()], 'This code has expired.'],
    'not started' => [['starts_at' => now()->addDay()], 'This code isn’t active yet.'],
    'used up' => [['max_uses' => 3, 'uses' => 3], 'This code has been fully used.'],
    'minimum' => [['min_subtotal' => 10000], 'Add 38.00 SAR more to use this code.'],
    'inactive' => [['is_active' => false], 'This code isn’t valid.'],
]);

it('keeps personal vouchers personal', function () {
    Coupon::query()->create([
        'company_id' => $this->kit->company->id, 'customer_id' => Customer::for($this->kit->otherCustomer)->id,
        'code' => 'SORRY-ABC', 'type' => CouponType::Percent, 'value' => 15,
    ]);

    ($this->checkout)($this->kit->delivery(['coupon_code' => 'SORRY-ABC']))
        ->assertUnprocessable()->assertJsonPath('errors.coupon_code.0', 'This code isn’t valid.');
    ($this->checkout)($this->kit->delivery(['coupon_code' => 'SORRY-ABC']), null, $this->kit->otherCustomer)
        ->assertCreated();
});

it('holds a card at checkout, captures it on delivery and releases it on cancel', function () {
    $this->kit->north->update(['auto_accept' => true]);
    $paid = Order::query()->where('code', ($this->checkout)($this->kit->pickup($this->kit->north, ['payment_method' => 'card']))->json('data.code'))->sole();
    expect($paid->payment_status)->toBe(PaymentStatus::Authorized)->and($paid->payment_reference)->toStartWith('sbx_');

    foreach (['preparing', 'ready', 'delivered'] as $status) {
        $this->actingAsApp($this->kit->northStaff, 'restaurant')->postJson("/api/v1/orders/{$paid->code}/status", ['status' => $status])->assertOk();
    }
    expect($paid->refresh()->payment_status)->toBe(PaymentStatus::Paid);

    $this->kit->north->update(['auto_accept' => false]);
    $cancelled = ($this->checkout)($this->kit->delivery(['payment_method' => 'card']));
    $this->actingAsApp($this->kit->customer, 'customer')->postJson('/api/v1/orders/'.$cancelled->json('data.code').'/cancel')->assertOk();
    expect(Order::query()->where('code', $cancelled->json('data.code'))->sole()->payment_status)->toBe(PaymentStatus::Voided);
});

it('offers cash only when no card gateway is configured', function () {
    $this->postJson('/api/v1/orders/quote', $this->kit->delivery())
        ->assertOk()->assertJsonPath('data.payment_methods', ['cash', 'card']);

    config(['platform.payments.card_driver' => null]);

    $this->postJson('/api/v1/orders/quote', $this->kit->delivery())
        ->assertOk()->assertJsonPath('data.payment_methods', ['cash']);

    ($this->checkout)($this->kit->delivery(['payment_method' => 'card']))
        ->assertUnprocessable()
        ->assertJsonPath('errors.payment_method.0', 'Card payment isn’t available yet. Please pay cash.');
});

it('never offers the sandbox card gateway in production', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(app(Payments::class)->supports(PaymentMethod::Card))->toBeFalse()
        ->and(app(Payments::class)->supports(PaymentMethod::Cash))->toBeTrue();
});

it('lets the customer cancel until the branch accepts, not after', function () {
    $code = ($this->checkout)($this->kit->delivery())->json('data.code');
    $this->actingAsApp($this->kit->northStaff, 'restaurant')->postJson("/api/v1/orders/{$code}/status", ['status' => 'accepted'])->assertOk();

    $this->actingAsApp($this->kit->customer, 'customer')
        ->postJson("/api/v1/orders/{$code}/cancel")
        ->assertStatus(409)
        ->assertJsonPath('message', 'The restaurant has already started on this order, so it can’t be cancelled here.');
});

it('shows customers their own orders only', function () {
    $code = ($this->checkout)($this->kit->delivery())->json('data.code');

    $this->actingAsApp($this->kit->otherCustomer, 'customer')->getJson("/api/v1/orders/{$code}")->assertForbidden();
    $this->actingAsApp($this->kit->otherCustomer, 'customer')->postJson("/api/v1/orders/{$code}/cancel")->assertForbidden();
    $this->actingAsApp($this->kit->otherCustomer, 'customer')->getJson('/api/v1/orders')->assertOk()->assertJsonCount(0, 'data');

    $this->actingAsApp($this->kit->customer, 'customer')->getJson('/api/v1/orders?active=1')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.code', $code);
});

it('keeps each branch board to its own orders and hides the delivery code from staff', function () {
    $code = ($this->checkout)($this->kit->delivery())->json('data.code');

    $this->actingAsApp($this->kit->northStaff, 'restaurant')->getJson("/api/v1/branches/{$this->kit->north->id}/orders")
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.delivery.code');
    $this->actingAsApp($this->kit->southStaff, 'restaurant')->getJson("/api/v1/branches/{$this->kit->north->id}/orders")->assertNotFound();
    $this->actingAsApp($this->kit->southStaff, 'restaurant')->postJson("/api/v1/orders/{$code}/status", ['status' => 'accepted'])->assertNotFound();
    $this->actingAsApp($this->kit->customer, 'customer')->postJson("/api/v1/orders/{$code}/status", ['status' => 'accepted'])->assertForbidden();
});

it('places pickup orders at the chosen branch and hands them over at the counter', function () {
    $code = ($this->checkout)($this->kit->pickup($this->kit->south))
        ->assertCreated()
        ->assertJsonPath('data.branch_id', $this->kit->south->id)
        ->assertJsonPath('data.money.delivery_fee', 0)
        ->assertJsonPath('data.delivery', null)
        ->json('data.code');

    $this->actingAsApp($this->kit->southStaff, 'restaurant');
    foreach (['accepted', 'preparing', 'ready', 'delivered'] as $status) {
        $this->postJson("/api/v1/orders/{$code}/status", ['status' => $status])->assertOk()->assertJsonPath('data.status', $status);
    }
});

it('saves addresses and orders to them', function () {
    $this->actingAsApp($this->kit->customer, 'customer');
    $id = $this->postJson('/api/v1/me/addresses', ['label' => 'Home', ...OrderKit::HOME, 'building' => '7'])
        ->assertCreated()->assertJsonPath('data.is_default', true)->json('data.id');

    $this->getJson('/api/v1/me/addresses')->assertOk()->assertJsonPath('data.0.label', 'Home');

    $data = $this->kit->delivery(['address_id' => $id]);
    unset($data['lat'], $data['lng']);
    ($this->checkout)($data)->assertCreated()->assertJsonPath('data.delivery.address.building', '7');

    $this->deleteJson("/api/v1/me/addresses/{$id}")->assertNoContent();
    $this->actingAsApp($this->kit->otherCustomer, 'customer')->deleteJson("/api/v1/me/addresses/{$id}")->assertNotFound();
});

it('keeps the blue plate’s zone with an address and on the order', function () {
    $this->actingAsApp($this->kit->customer, 'customer');
    $id = $this->postJson('/api/v1/me/addresses', ['label' => 'Villa', ...OrderKit::HOME, 'zone' => '66', 'street' => '820', 'building' => '12'])
        ->assertCreated()->assertJsonPath('data.zone', '66')->json('data.id');
    $this->postJson('/api/v1/me/addresses', ['label' => 'Bad', ...OrderKit::HOME, 'zone' => str_repeat('9', 11)])
        ->assertUnprocessable()->assertJsonValidationErrors('zone');

    $data = $this->kit->delivery(['address_id' => $id]);
    unset($data['lat'], $data['lng']);
    ($this->checkout)($data)->assertCreated()->assertJsonPath('data.delivery.address.zone', '66');

    // A pin typed at checkout keeps its zone too.
    $pinned = ['save_address' => true, 'address' => ['zone' => '25', 'street' => '340', 'building' => '5']];
    $code = ($this->checkout)($this->kit->delivery([...$pinned, 'lat' => 24.7300, 'lng' => 46.7100]))->assertCreated()->json('data.code');
    expect(Order::query()->where('code', $code)->sole()->delivery_address['zone'] ?? null)->toBe('25');
});

it('keeps the phone and car plate with an address and hands them to the driver', function () {
    $this->actingAsApp($this->kit->customer, 'customer');
    $this->postJson('/api/v1/me/addresses', ['label' => 'Home', ...OrderKit::HOME, 'phone' => '+974 5555 1234', 'car_plate' => '123456'])
        ->assertCreated()
        ->assertJsonPath('data.phone', '+974 5555 1234')
        ->assertJsonPath('data.car_plate', '123456');
    $this->postJson('/api/v1/me/addresses', ['label' => 'Work', ...OrderKit::HOME, 'phone' => 'call me'])
        ->assertUnprocessable()->assertJsonValidationErrors('phone');

    $address = Address::query()->where('label', 'Home')->sole();
    expect(DB::table('addresses')->where('id', $address->id)->value('phone'))->not->toContain('5555');
});

it('saves a point pinned at checkout to the customer’s addresses, once', function () {
    $pinned = ['save_address' => true, 'address' => ['building' => '9', 'phone' => '+97455550000', 'car_plate' => '777']];

    $order = Order::query()->where('code', ($this->checkout)($this->kit->delivery($pinned))->assertCreated()->json('data.code'))->sole();
    ($this->checkout)($this->kit->delivery($pinned))->assertCreated();

    $address = Address::query()->where('customer_id', $order->customer_id)->sole();
    expect($address->label)->toBe('Home')
        ->and($address->building)->toBe('9')
        ->and($address->phone)->toBe('+97455550000')
        ->and($address->car_plate)->toBe('777')
        ->and($address->is_default)->toBeTrue()
        ->and($order->address_id)->toBe($address->id)
        ->and($order->delivery_address)->toMatchArray(['phone' => '+97455550000', 'car_plate' => '777']);

    // Without the flag nothing new is kept.
    ($this->checkout)($this->kit->delivery(['lat' => OrderKit::HOME['lat'] + 0.01, 'address' => ['building' => '1']]))->assertCreated();
    expect(Address::query()->where('customer_id', $order->customer_id)->count())->toBe(1);
});

it('sends the order out with the door details typed on an already saved spot', function () {
    $this->actingAsApp($this->kit->customer, 'customer');
    $this->postJson('/api/v1/me/addresses', ['label' => 'Tower', ...OrderKit::HOME, 'building' => '9', 'apartment' => '12'])->assertCreated();

    $typed = ['save_address' => true, 'address' => ['building' => '9', 'floor' => '4', 'apartment' => '41', 'directions' => ' Blue door ', 'phone' => '']];
    $order = Order::query()->where('code', ($this->checkout)($this->kit->delivery($typed))->assertCreated()->json('data.code'))->sole();

    // The driver gets the door typed for this order…
    expect($order->delivery_address)->toMatchArray(['label' => 'Tower', 'building' => '9', 'floor' => '4', 'apartment' => '41', 'directions' => 'Blue door']);

    // …and the saved address gains what it lacked, keeping what it had.
    $address = Address::query()->where('customer_id', $order->customer_id)->sole();
    expect($address->id)->toBe($order->address_id)
        ->and($address->apartment)->toBe('12')
        ->and($address->floor)->toBe('4')
        ->and($address->directions)->toBe('Blue door')
        ->and($address->phone)->toBeNull();
});

it('rejects a cart that breaks the menu rules, line by line', function () {
    ($this->checkout)($this->kit->delivery(['items' => [['product_id' => $this->kit->burger->id, 'quantity' => 1]]]))
        ->assertUnprocessable()
        ->assertJsonPath('errors', ['items.0.option_ids' => ['Choose at least 1 for “Size”.']]);

    expect(Order::query()->count())->toBe(0);
});

it('records the order status timeline in order and in the customer’s language', function () {
    $code = ($this->checkout)($this->kit->delivery())->json('data.code');
    $this->actingAsApp($this->kit->northStaff, 'restaurant')->postJson("/api/v1/orders/{$code}/status", ['status' => 'accepted']);

    $this->actingAsApp($this->kit->customer, 'customer')->withHeader('Accept-Language', 'ar')
        ->getJson("/api/v1/orders/{$code}")
        ->assertJsonPath('data.status_label', 'تم قبول الطلب')
        ->assertJsonPath('data.timeline.*.status', ['placed', 'pending_acceptance', 'accepted']);

    expect(Order::query()->where('code', $code)->sole()->status)->toBe(OrderStatus::Accepted);
});

it('quotes and places a delivery at the branch the customer picked when it delivers there', function () {
    $picked = $this->kit->delivery(['branch_id' => $this->kit->south->id]);

    $this->postJson('/api/v1/orders/quote', $picked)
        ->assertOk()
        ->assertJsonPath('data.branch.id', $this->kit->south->id);

    $code = ($this->checkout)($picked)->assertCreated()->assertJsonPath('data.branch_id', $this->kit->south->id)->json('data.code');
    expect(Order::query()->where('code', $code)->sole()->branch_id)->toBe($this->kit->south->id);

    // Another brand's branch is no choice at all: routing picks as usual.
    $this->postJson('/api/v1/orders/quote', $this->kit->delivery(['branch_id' => 999999]))
        ->assertOk()
        ->assertJsonPath('data.branch.id', $this->kit->north->id);
});
