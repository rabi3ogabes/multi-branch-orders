<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Notifications\BranchOrderPush;
use App\Domain\Orders\Events\CustomerCheckedIn;
use App\Domain\Orders\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->kit->south->update(['drive_thru' => true, 'drive_thru_lanes' => [['en' => 'Lane 1', 'ar' => 'المسار 1'], ['en' => 'Lane 2', 'ar' => 'المسار 2']]]);
    $this->driveThru = fn (array $overrides = []) => $this->kit->pickup($this->kit->south, ['type' => 'drive_thru', ...$overrides]);
    $this->checkout = fn (array $payload, $user = null) => $this->actingAsApp($user ?? $this->kit->customer, 'customer')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $payload);
});

it('places a drive-thru order with the car, keeps the car, and hands it over at the window', function () {
    $code = ($this->checkout)(($this->driveThru)(['vehicle' => ['plate' => ' 123 456 ', 'color' => 'White', 'make' => 'Land Cruiser'], 'save_vehicle' => true]))
        ->assertCreated()
        ->assertJsonPath('data.type', 'drive_thru')
        ->assertJsonPath('data.money.delivery_fee', 0)
        ->assertJsonPath('data.delivery', null)
        ->assertJsonPath('data.drive_thru.vehicle', ['plate' => '123 456', 'color' => 'White', 'make' => 'Land Cruiser'])
        ->assertJsonPath('data.drive_thru.lanes', ['Lane 1', 'Lane 2'])
        ->assertJsonPath('data.drive_thru.arrived_at', null)
        ->json('data.code');

    $this->getJson('/api/v1/me/vehicles')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.plate', '123 456')
        ->assertJsonPath('data.0.is_default', true);

    $this->actingAsApp($this->kit->southStaff, 'restaurant');
    foreach (['accepted', 'preparing', 'ready', 'delivered'] as $status) {
        $this->postJson("/api/v1/orders/{$code}/status", ['status' => $status])->assertOk();
    }
});

it('orders with a saved car and refuses drive-thru without a car or at a branch without one', function () {
    $this->actingAsApp($this->kit->customer, 'customer');
    $car = $this->postJson('/api/v1/me/vehicles', ['plate' => 'ab 12', 'color' => 'Black'])->assertCreated()
        ->assertJsonPath('data.plate', 'AB 12')->json('data.id');
    $this->postJson('/api/v1/me/vehicles', ['plate' => 'AB 12', 'color' => 'Red'])->assertUnprocessable()->assertJsonValidationErrors('plate');

    ($this->checkout)(($this->driveThru)(['vehicle_id' => $car]))->assertCreated()
        ->assertJsonPath('data.drive_thru.vehicle.plate', 'AB 12');

    ($this->checkout)(($this->driveThru)())->assertUnprocessable()->assertJsonValidationErrors('vehicle');
    ($this->checkout)(($this->driveThru)(['vehicle_id' => $car]), $this->kit->otherCustomer)->assertUnprocessable()->assertJsonValidationErrors('vehicle_id');
    ($this->checkout)($this->kit->pickup($this->kit->north, ['type' => 'drive_thru', 'vehicle_id' => $car]))
        ->assertUnprocessable()->assertJsonValidationErrors('branch_id');

    $this->actingAsApp($this->kit->otherCustomer, 'customer')->deleteJson("/api/v1/me/vehicles/{$car}")->assertNotFound();
    $this->actingAsApp($this->kit->customer, 'customer')->deleteJson("/api/v1/me/vehicles/{$car}")->assertNoContent();
    expect(Order::query()->count())->toBe(1);
});

it('tells the branch the customer is on the way and then at the window, in a lane', function () {
    $code = ($this->checkout)(($this->driveThru)(['vehicle' => ['plate' => '777', 'color' => 'Silver']]))->json('data.code');
    Event::fake([CustomerCheckedIn::class]);

    $this->postJson("/api/v1/orders/{$code}/on-the-way")->assertOk()
        ->assertJsonPath('data.drive_thru.arrived_at', null)
        ->assertJsonPath('data.drive_thru.on_the_way_at', fn ($at) => $at !== null);
    $this->postJson("/api/v1/orders/{$code}/on-the-way")->assertOk();

    $this->postJson("/api/v1/orders/{$code}/arrived")->assertUnprocessable()->assertJsonValidationErrors('lane');
    $this->postJson("/api/v1/orders/{$code}/arrived", ['lane' => 3])->assertUnprocessable()->assertJsonValidationErrors('lane');
    $this->postJson("/api/v1/orders/{$code}/arrived", ['lane' => 2])->assertOk()
        ->assertJsonPath('data.drive_thru.lane', 2)
        ->assertJsonPath('data.drive_thru.lane_name', 'Lane 2');
    $this->postJson("/api/v1/orders/{$code}/arrived", ['lane' => 2])->assertOk();

    Event::assertDispatchedTimes(CustomerCheckedIn::class, 2);
    Event::assertDispatched(CustomerCheckedIn::class, fn (CustomerCheckedIn $e) => $e->kind === 'arrived' && $e->order->lane === 2);

    // Only the customer who placed it, and only drive-thru orders.
    $this->actingAsApp($this->kit->otherCustomer, 'customer')->postJson("/api/v1/orders/{$code}/arrived", ['lane' => 1])->assertForbidden();
    $pickup = ($this->checkout)($this->kit->pickup($this->kit->south))->json('data.code');
    $this->postJson("/api/v1/orders/{$pickup}/arrived")->assertConflict();
});

it('follows a shared location: close tells the kitchen, pulling up checks the car in', function () {
    $code = ($this->checkout)(($this->driveThru)(['vehicle' => ['plate' => '777', 'color' => 'Silver']]))->json('data.code');
    $south = $this->kit->south->refresh();
    $at = fn (float $metresNorth) => ['lat' => $south->lat + $metresNorth / 111_195, 'lng' => $south->lng];
    Event::fake([CustomerCheckedIn::class]);

    // Far away: the board hears the distance, the customer is neither close nor here.
    $this->postJson("/api/v1/orders/{$code}/location", $at(5000))->assertOk()
        ->assertJsonPath('data.drive_thru.distance_m', fn ($m) => abs($m - 5000) <= 5)
        ->assertJsonPath('data.drive_thru.approach_m', 1500)
        ->assertJsonPath('data.drive_thru.on_the_way_at', null);
    Event::assertDispatched(CustomerCheckedIn::class, fn (CustomerCheckedIn $e) => $e->kind === 'located');

    // A second ping within ten seconds is ignored.
    $this->postJson("/api/v1/orders/{$code}/location", $at(1000))->assertOk()
        ->assertJsonPath('data.drive_thru.distance_m', fn ($m) => abs($m - 5000) <= 5);

    // Inside the approach distance: "close", once, and they count as on the way.
    $this->travel(15)->seconds();
    $this->postJson("/api/v1/orders/{$code}/location", $at(1000))->assertOk()
        ->assertJsonPath('data.drive_thru.on_the_way_at', fn ($t) => $t !== null)
        ->assertJsonPath('data.drive_thru.arrived_at', null);
    $this->travel(15)->seconds();
    $this->postJson("/api/v1/orders/{$code}/location", $at(800))->assertOk();
    Event::assertDispatchedTimes(CustomerCheckedIn::class, 2);
    Event::assertDispatched(CustomerCheckedIn::class, fn (CustomerCheckedIn $e) => $e->kind === 'close' && $e->order->customer_distance_m === 1000);

    // At the branch: checked in, with no lane yet as there are two.
    $this->travel(15)->seconds();
    $this->postJson("/api/v1/orders/{$code}/location", $at(60))->assertOk()
        ->assertJsonPath('data.drive_thru.arrived_at', fn ($t) => $t !== null)
        ->assertJsonPath('data.drive_thru.lane', null);
    Event::assertDispatched(CustomerCheckedIn::class, fn (CustomerCheckedIn $e) => $e->kind === 'arrived');
    $this->postJson("/api/v1/orders/{$code}/arrived", ['lane' => 1])->assertOk()->assertJsonPath('data.drive_thru.lane', 1);

    // Only the position's distance is kept, and it goes stale.
    $order = Order::query()->where('code', $code)->sole();
    expect($order->customer_distance_m)->toBe(60);
    $this->travel(4)->minutes();
    $this->getJson("/api/v1/orders/{$code}")->assertOk()->assertJsonPath('data.drive_thru.distance_m', null);

    // Owner only, drive-thru only, coordinates checked.
    $this->postJson("/api/v1/orders/{$code}/location", ['lat' => 120, 'lng' => 0])->assertUnprocessable()->assertJsonValidationErrors('lat');
    $this->actingAsApp($this->kit->otherCustomer, 'customer')->postJson("/api/v1/orders/{$code}/location", $at(10))->assertForbidden();
    $pickup = ($this->checkout)($this->kit->pickup($this->kit->south))->json('data.code');
    $this->postJson("/api/v1/orders/{$pickup}/location", $at(10))->assertConflict();
});

it('checks a sharing customer in to the only lane', function () {
    $this->kit->south->update(['drive_thru_lanes' => [['en' => 'Window', 'ar' => 'النافذة']]]);
    $code = ($this->checkout)(($this->driveThru)(['vehicle' => ['plate' => '777', 'color' => 'Silver']]))->json('data.code');
    $south = $this->kit->south->refresh();

    $this->postJson("/api/v1/orders/{$code}/location", ['lat' => $south->lat, 'lng' => $south->lng])->assertOk()
        ->assertJsonPath('data.drive_thru.lane', 1)
        ->assertJsonPath('data.drive_thru.lane_name', 'Window');
});

it('wakes the tablet with the car and the lane', function () {
    $code = ($this->checkout)(($this->driveThru)(['vehicle' => ['plate' => '777', 'color' => 'Silver', 'make' => 'Patrol']]))->json('data.code');
    $order = Order::query()->where('code', $code)->sole();
    $order->update(['lane' => 1]);

    $message = app(BranchOrderPush::class)->message($order->refresh(), $order->branch_id, BranchOrderPush::ARRIVED, 0, 2, 'ar');

    expect($message->data['title'])->toBe('سيارة بانتظار الطلب · #'.$code)
        ->and($message->data['body'])->toBe('Silver Patrol · 777 · المسار 1');
});

it('shows drive-thru on the storefront only where the branch offers it', function () {
    $this->getJson('/api/v1/brands/burger-house/storefront?lat=24.6700&lng=46.7000')
        ->assertOk()
        ->assertJsonPath('data.branch.id', $this->kit->south->id)
        ->assertJsonPath('data.drive_thru.available', true)
        ->assertJsonPath('data.drive_thru.lanes', ['Lane 1', 'Lane 2']);

    $this->getJson('/api/v1/brands/burger-house/storefront?lat=24.7000&lng=46.7000')
        ->assertJsonPath('data.branch.id', $this->kit->north->id)
        ->assertJsonPath('data.drive_thru', ['available' => false, 'prep_min' => null, 'lanes' => []]);
});

it('forgets the cars when the account is deleted', function () {
    $this->actingAsApp($this->kit->customer, 'customer')->postJson('/api/v1/me/vehicles', ['plate' => '1', 'color' => 'Blue'])->assertCreated();
    $customer = Customer::for($this->kit->customer);

    $this->deleteJson('/api/v1/me')->assertSuccessful();

    expect($customer->vehicles()->count())->toBe(0);
});
