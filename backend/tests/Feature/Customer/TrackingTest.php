<?php

use App\Domain\Dispatch\Dispatcher;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\LocationIngest;
use App\Domain\Dispatch\TripFlow;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Domain\Tracking\Events\TrackingDriverMoved;
use App\Domain\Tracking\Events\TrackingUpdated;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\Channel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->now = CarbonImmutable::parse('2026-12-17 12:00:00', 'UTC');
    $this->travelTo($this->now);
    $this->kit = OrderKit::build();
    $this->kit->customer->update(['name' => 'Sara Private', 'phone' => '+966511112222']);

    $this->order = $this->kit->deliveryOrder($this->kit->north, overrides: [
        'tracking_token' => Order::newTrackingToken(),
        'status' => 'preparing',
        'promised_at' => $this->now->addMinutes(12)->addSeconds(30),
    ]);
    $this->track = fn (?string $token, ?string $code = null) => $this->getJson('/api/v1/track/'.($code ?? $this->order->code).($token === null ? '' : '?k='.$token));
});

it('answers 404 without the right token, exactly like an unknown code', function () {
    $unknown = ($this->track)('x', 'NOPE99')->assertNotFound()->json('message');

    expect(($this->track)(null)->assertNotFound()->json('message'))->toBe($unknown)
        ->and(($this->track)(Str::random(32))->assertNotFound()->json('message'))->toBe($unknown)
        ->and(($this->track)(strtoupper((string) $this->order->tracking_token))->assertNotFound()->json('message'))->toBe($unknown);
});

it('shows the order to anyone with the link, without the customer’s details', function () {
    $response = ($this->track)($this->order->tracking_token)
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex')
        ->assertJsonPath('data.code', $this->order->code)
        ->assertJsonPath('data.status', 'preparing')
        ->assertJsonPath('data.status_label', 'Being prepared')
        ->assertJsonPath('data.is_final', false)
        ->assertJsonPath('data.type', 'delivery')
        ->assertJsonPath('data.brand.colors.primary', '#D98A1F')
        ->assertJsonPath('data.branch.location.lat', 24.7)
        ->assertJsonPath('data.destination', ['lat' => 24.715, 'lng' => 46.7])
        ->assertJsonPath('data.eta.promised_at', '2026-12-17T12:12:30Z')
        ->assertJsonPath('data.eta.minutes_left', 13)
        ->assertJsonPath('data.driver', null)
        ->assertJsonPath('data.delivery_code', '4821')
        ->assertJsonPath('data.total', 6400)
        ->assertJsonPath('data.realtime.channel', 'track.'.$this->order->tracking_token);

    $body = (string) $response->getContent();
    expect($body)->not->toContain('Sara')
        ->and($body)->not->toContain('966511112222')
        ->and($body)->not->toContain('Tahlia')
        ->and($body)->not->toContain('Gate 3');
});

it('shows the driver only while one is bringing the order, and hides the code once final', function () {
    $driver = $this->kit->driver(24.7100, 46.7000);
    $this->order->forceFill(['status' => 'on_the_way', 'driver_id' => $driver->user_id])->save();

    ($this->track)($this->order->tracking_token)
        ->assertOk()
        ->assertJsonPath('data.driver.name', strtok($driver->user->name, ' '))
        ->assertJsonPath('data.driver.vehicle', 'motorbike')
        ->assertJsonPath('data.driver.location.lat', 24.71)
        ->assertJsonMissingPath('data.driver.rating');

    $this->order->forceFill(['status' => 'delivered', 'delivered_at' => $this->now])->save();
    ($this->track)($this->order->tracking_token)
        ->assertOk()
        ->assertJsonPath('data.is_final', true)
        ->assertJsonPath('data.driver', null)
        ->assertJsonPath('data.delivery_code', null)
        ->assertJsonPath('data.eta.minutes_left', null);
});

it('gives the customer the tracking link and the driver card; staff get only who is collecting', function () {
    $driver = $this->kit->driver();
    $this->order->forceFill(['status' => 'picked_up', 'driver_id' => $driver->user_id])->save();

    $this->actingAsApp($this->kit->customer, 'customer')->getJson("/api/v1/orders/{$this->order->code}")
        ->assertOk()
        ->assertJsonPath('data.tracking_url', config('app.url').'/t/'.$this->order->code.'?k='.$this->order->tracking_token)
        ->assertJsonPath('data.driver.phone', $driver->user->phone)
        ->assertJsonPath('data.driver.rating', 5)
        ->assertJsonPath('data.can_rate', false)
        ->assertJsonPath('data.points_earned', 0);

    $this->actingAsApp($this->kit->northStaff, 'restaurant')->getJson("/api/v1/branches/{$this->kit->north->id}/orders")
        ->assertOk()
        ->assertJsonPath('data.0.driver', [
            'id' => $driver->id,
            'name' => $driver->user->name,
            'phone' => $driver->user->phone,
            'vehicle' => $driver->vehicle->value,
        ])
        ->assertJsonMissingPath('data.0.tracking_url')
        ->assertJsonMissingPath('data.0.can_rate')
        ->assertJsonMissingPath('data.0.rating')
        ->assertJsonMissingPath('data.0.points_redeemed')
        ->assertJsonMissingPath('data.0.points_earned');
});

it('gives every new order a tracking token', function () {
    $response = $this->actingAsApp($this->kit->customer, 'customer')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $this->kit->delivery())
        ->assertCreated();

    $order = Order::query()->where('code', $response->json('data.code'))->sole();
    expect($order->tracking_token)->toMatch('/^[A-Za-z0-9]{32}$/')
        ->and($response->json('data.tracking_url'))->toEndWith('/t/'.$order->code.'?k='.$order->tracking_token);
});

it('broadcasts tracking.updated on the public channel for every status change and reroute', function () {
    Event::fake([TrackingUpdated::class]);

    app(OrderStateMachine::class)->transition($this->order, OrderStatus::Ready, Actor::system());

    Event::assertDispatched(TrackingUpdated::class, function (TrackingUpdated $event) {
        $channels = $event->broadcastOn();
        $payload = $event->broadcastWith();

        return $event->broadcastAs() === 'tracking.updated'
            && $channels[0] instanceof Channel && $channels[0]->name === 'track.'.$this->order->tracking_token
            && $payload['status'] === 'ready'
            && $payload['is_final'] === false
            && $payload['eta']['minutes_left'] === 13
            && array_key_exists('driver', $payload);
    });

    $pending = $this->kit->order($this->kit->north, ['status' => 'pending_acceptance', 'tracking_token' => Order::newTrackingToken()]);
    app(OrderStateMachine::class)->reroute($pending, $this->kit->south, 10, 25, Actor::system());
    Event::assertDispatchedTimes(TrackingUpdated::class, 2);
});

it('broadcasts in the customer’s language, whatever the worker’s is', function () {
    $user = $this->order->customer->user;
    $label = function (string $customer, string $worker) use ($user): string {
        $user->forceFill(['locale' => $customer])->save();
        app()->setLocale($worker);
        $label = (new TrackingUpdated(Order::query()->findOrFail($this->order->id)))->broadcastWith()['status_label'];
        expect(app()->getLocale())->toBe($worker);

        return $label;
    };
    $status = $this->order->status->value;

    expect($label('ar', 'en'))->toBe(__('orders.status.'.$status, [], 'ar'))
        ->and($label('en', 'ar'))->toBe(__('orders.status.'.$status, [], 'en'));
});

it('broadcasts the driver position at most every 5 seconds per order', function () {
    Event::fake([TrackingDriverMoved::class]);
    $driver = $this->kit->driver(24.7010, 46.7000);
    $this->order->forceFill(['status' => 'ready'])->save();
    app(Dispatcher::class)->sweep(CarbonImmutable::now());
    app(TripFlow::class)->accept($driver, DriverOffer::query()->where('status', OfferStatus::Pending)->sole());
    expect($this->order->refresh()->status)->toBe(OrderStatus::DriverAssigned);

    $ping = fn (float $lat) => app(LocationIngest::class)->ingest($driver->refresh(), [[
        'lat' => $lat, 'lng' => 46.7, 'recorded_at' => CarbonImmutable::now(),
    ]]);

    $ping(24.7020);
    $this->travel(3)->seconds();
    $ping(24.7030);
    Event::assertDispatchedTimes(TrackingDriverMoved::class, 1);

    $this->travel(3)->seconds();
    $ping(24.7040);
    Event::assertDispatchedTimes(TrackingDriverMoved::class, 2);
    Event::assertDispatched(TrackingDriverMoved::class, fn (TrackingDriverMoved $e) => $e->broadcastAs() === 'tracking.driver'
        && $e->broadcastOn()[0]->name === 'track.'.$this->order->tracking_token
        && $e->broadcastWith() === ['lat' => 24.704, 'lng' => 46.7, 'updated_at' => CarbonImmutable::now()->toIso8601ZuluString()]);
});
