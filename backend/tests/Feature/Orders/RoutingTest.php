<?php

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Support\OpeningHours;
use App\Domain\Customers\Models\Customer;
use App\Domain\Menu\Models\BranchOption;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Pricing\CartPricer;
use App\Domain\Orders\Routing\RouteUnavailable;
use App\Domain\Orders\Routing\RoutingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->routing = app(RoutingService::class);
    $this->lines = fn (?array $cart = null) => app(CartPricer::class)->resolve($this->kit->brand->id, $cart ?? $this->kit->cart());
    $this->route = fn (?array $at = null, array $exclude = []) => $this->routing->forDelivery(
        $this->kit->brand->id, ($at ?? OrderKit::HOME)['lat'], ($at ?? OrderKit::HOME)['lng'], ($this->lines)(), null, null, $exclude,
    );
});

/** Fill a branch's kitchen with $count accepted orders. */
function loadKitchen(OrderKit $kit, $branch, int $count): void
{
    $customer = Customer::for($kit->otherCustomer);
    for ($i = 0; $i < $count; $i++) {
        Order::query()->create([
            'code' => Order::newCode(), 'company_id' => $kit->company->id, 'brand_id' => $kit->brand->id,
            'branch_id' => $branch->id, 'original_branch_id' => $branch->id, 'customer_id' => $customer->id,
            'type' => 'delivery', 'status' => OrderStatus::Accepted, 'subtotal' => 1000, 'total' => 1000,
            'currency' => 'SAR', 'payment_method' => 'cash', 'payment_status' => 'pending',
            'predicted_prep_min' => 10, 'quoted_eta_min' => 30, 'idempotency_key' => 'load-'.$branch->id.'-'.$i, 'request_hash' => 'x',
        ]);
    }
}

it('sends the order to the nearest branch when kitchens are equally free', function () {
    $quote = ($this->route)();

    expect($quote->branch->id)->toBe($this->kit->north->id)
        ->and($quote->distanceKm)->toBeLessThan(1.0)
        ->and($quote->subtotal())->toBe(OrderKit::CART_SUBTOTAL);
});

it('says when nobody delivers to the address', function () {
    ($this->route)(OrderKit::FAR);
})->throws(RouteUnavailable::class, 'We don’t deliver to this address yet.');

it('skips a branch outside its opening hours', function () {
    $this->kit->north->update(['opening_hours' => array_fill_keys(OpeningHours::DAYS, [['18:00', '23:00']])]);
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00', 'Asia/Riyadh'));

    expect(($this->route)()->branch->id)->toBe($this->kit->south->id);
});

it('says when the brand opens if every branch is closed', function () {
    foreach ([$this->kit->north, $this->kit->south] as $branch) {
        $branch->update(['opening_hours' => array_fill_keys(OpeningHours::DAYS, [['18:00', '23:00']])]);
    }
    $this->travelTo(CarbonImmutable::parse('2026-12-16 10:00', 'Asia/Riyadh'));

    try {
        ($this->route)();
        $this->fail('Expected RouteUnavailable');
    } catch (RouteUnavailable $e) {
        expect($e->reason)->toBe('closed')
            ->and($e->getMessage())->toBe('Closed now. Opens at 18:00.')
            ->and($e->availableAt?->setTimezone('Asia/Riyadh')->format('Y-m-d H:i'))->toBe('2026-12-16 18:00');
    }
});

it('skips a branch where an item is sold out and names it when it is sold out everywhere', function () {
    BranchProduct::query()->create(['branch_id' => $this->kit->north->id, 'product_id' => $this->kit->fries->id, 'is_available' => true, 'out_of_stock_until' => now()->addHour()]);

    expect(($this->route)()->branch->id)->toBe($this->kit->south->id);

    BranchOption::query()->create(['branch_id' => $this->kit->south->id, 'option_id' => $this->kit->options['cheese']->id, 'is_available' => false]);

    try {
        ($this->route)();
        $this->fail('Expected RouteUnavailable');
    } catch (RouteUnavailable $e) {
        expect($e->reason)->toBe('items')->and($e->items)->toBe(['Fries'])
            ->and($e->getMessage())->toBe('Not available right now: Fries.');
    }
});

it('comes back to a branch once its sold-out item restocks', function () {
    BranchProduct::query()->create(['branch_id' => $this->kit->north->id, 'product_id' => $this->kit->fries->id, 'is_available' => true, 'out_of_stock_until' => now()->addMinutes(30)]);
    expect(($this->route)()->branch->id)->toBe($this->kit->south->id);

    $this->travel(31)->minutes();

    expect(($this->route)()->branch->id)->toBe($this->kit->north->id);
});

it('prefers a farther idle kitchen over a nearly full one', function () {
    $this->kit->north->update(['max_parallel_orders' => 10]);
    loadKitchen($this->kit, $this->kit->north, 9);

    $quote = ($this->route)();

    expect($quote->branch->id)->toBe($this->kit->south->id)
        ->and($quote->distanceKm)->toBeGreaterThan(3.0);
});

it('never routes to a branch over its hard load limit', function () {
    $this->kit->north->update(['max_parallel_orders' => 4]);
    $this->kit->south->update(['max_parallel_orders' => 4]);
    loadKitchen($this->kit, $this->kit->north, 6);

    expect(($this->route)()->branch->id)->toBe($this->kit->south->id);

    loadKitchen($this->kit, $this->kit->south, 6);
    ($this->route)();
})->throws(RouteUnavailable::class, 'Very busy right now.');

it('gives the time a paused branch is back', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 12:00', 'Asia/Riyadh'));
    foreach ([$this->kit->north, $this->kit->south] as $branch) {
        $branch->update(['status' => BranchStatus::Paused, 'paused_until' => now()->addMinutes(20)]);
    }

    try {
        ($this->route)();
        $this->fail('Expected RouteUnavailable');
    } catch (RouteUnavailable $e) {
        expect($e->reason)->toBe('paused')->and($e->getMessage())->toBe('Not taking orders right now. Back at 12:20.');
    }
});

it('adds busy-mode minutes to the ETA and spills delivery orders to an idle sister', function () {
    $idle = $this->routing->forPickup($this->kit->north, ($this->lines)());
    $this->kit->north->update(['status' => BranchStatus::Busy, 'busy_extra_minutes' => 15]);

    $busy = $this->routing->forPickup($this->kit->north->refresh(), ($this->lines)());
    expect($busy->etaMinutes - $idle->etaMinutes)->toBe(15);

    // 15 extra minutes outweigh the 3 km to the idle branch.
    expect(($this->route)()->branch->id)->toBe($this->kit->south->id);
});

it('leans towards the branch a customer ordered from last time', function () {
    $customer = Customer::for($this->kit->customer);
    $routing = $this->routing;
    $lines = ($this->lines)();

    // Halfway between: south is only slightly farther.
    $middle = ['lat' => 24.6875, 'lng' => 46.7000];
    expect($routing->forDelivery($this->kit->brand->id, $middle['lat'], $middle['lng'], $lines, $customer)->branch->id)->toBe($this->kit->north->id);

    Order::query()->create([
        'code' => Order::newCode(), 'company_id' => $this->kit->company->id, 'brand_id' => $this->kit->brand->id,
        'branch_id' => $this->kit->south->id, 'original_branch_id' => $this->kit->south->id, 'customer_id' => $customer->id,
        'type' => 'delivery', 'status' => OrderStatus::Delivered, 'subtotal' => 1000, 'total' => 1000, 'currency' => 'SAR',
        'payment_method' => 'cash', 'payment_status' => 'paid', 'predicted_prep_min' => 10, 'quoted_eta_min' => 30,
        'idempotency_key' => 'history-1', 'request_hash' => 'x',
    ]);

    expect($routing->forDelivery($this->kit->brand->id, $middle['lat'], $middle['lng'], $lines, $customer)->branch->id)->toBe($this->kit->south->id);
});

it('uses the branch price and charges delivery by distance tier', function () {
    BranchProduct::query()->create(['branch_id' => $this->kit->north->id, 'product_id' => $this->kit->burger->id, 'price_override' => 2800, 'is_available' => true]);
    $this->kit->setting('delivery.fee_tiers', [[1, 500], [5, 900]]);

    $near = ($this->route)();
    expect($near->subtotal())->toBe(OrderKit::CART_SUBTOTAL - 200)->and($near->deliveryFee)->toBe(500);

    $farther = ($this->route)(['lat' => 24.6600, 'lng' => 46.7000]); // ~1.1 km from south
    expect($farther->branch->id)->toBe($this->kit->south->id)->and($farther->deliveryFee)->toBe(900);
});

it('delivers free above the threshold and refuses orders under the minimum', function () {
    $this->kit->setting('delivery.free_over', 6000);
    expect(($this->route)()->deliveryFee)->toBe(0);

    $this->kit->setting('delivery.min_order', 10000);
    ($this->route)();
})->throws(RouteUnavailable::class, 'The minimum for delivery is 100.00 SAR.');

it('enforces choice rules per cart line', function (array $optionKeys, string $message) {
    $ids = array_map(fn (string $k) => $this->kit->options[$k]->id, $optionKeys);

    try {
        ($this->lines)([['product_id' => $this->kit->burger->id, 'quantity' => 1, 'option_ids' => $ids]]);
        $this->fail('Expected ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors())->toBe(['items.0.option_ids' => [$message]]);
    }
})->with([
    'required size missing' => [['cheese'], 'Choose at least 1 for “Size”.'],
    'two sizes' => [['regular', 'large'], 'Choose at most 1 for “Size”.'],
    'three extras' => [['regular', 'cheese', 'bacon', 'egg'], 'Choose at most 2 for “Extras”.'],
    'same choice twice' => [['regular', 'regular'], 'Each choice can be picked once.'],
]);

it('rejects products of another brand and options of another product', function () {
    $other = Product::factory()->create();

    expect(fn () => ($this->lines)([['product_id' => $other->id, 'quantity' => 1]]))
        ->toThrow(ValidationException::class, 'This item is no longer on the menu.')
        ->and(fn () => ($this->lines)([['product_id' => $this->kit->fries->id, 'quantity' => 1, 'option_ids' => [$this->kit->options['cheese']->id]]]))
        ->toThrow(ValidationException::class, 'One of the choices is no longer offered.');
});

it('sends a delivery to the branch the customer picked when it delivers there', function () {
    $lines = ($this->lines)();
    $route = fn (?int $chosen) => $this->routing->forDelivery(
        $this->kit->brand->id, OrderKit::HOME['lat'], OrderKit::HOME['lng'], $lines, chosenBranchId: $chosen,
    );

    // North is nearer and wins on its own; south was picked and covers home.
    expect($route(null)->branch->id)->toBe($this->kit->north->id)
        ->and($route($this->kit->south->id)->branch->id)->toBe($this->kit->south->id);
});

it('keeps the automatic choice when the picked branch cannot deliver the order', function () {
    $lines = ($this->lines)();
    $route = fn (int $chosen) => $this->routing->forDelivery(
        $this->kit->brand->id, OrderKit::HOME['lat'], OrderKit::HOME['lng'], $lines, chosenBranchId: $chosen,
    )->branch->id;

    // Picked, but its zone doesn't reach home.
    $faraway = Branch::factory()->for($this->kit->brand)->at(OrderKit::FAR['lat'], OrderKit::FAR['lng'], 2)->create(['slug' => 'faraway']);
    expect($route($faraway->id))->toBe($this->kit->north->id);

    // Picked and covering, but paused right now.
    $this->kit->south->update(['status' => BranchStatus::Paused, 'paused_until' => now()->addHour()]);
    expect($route($this->kit->south->id))->toBe($this->kit->north->id);
});
