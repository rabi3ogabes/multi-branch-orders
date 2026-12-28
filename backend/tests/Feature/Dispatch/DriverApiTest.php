<?php

use App\Domain\Dispatch\CashLedger;
use App\Domain\Dispatch\Dispatcher;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\Events\OfferMade;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Dispatch\Presenters\OfferPresenter;
use App\Domain\Dispatch\TripFlow;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverLocation;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Drivers\Models\DriverShift;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\Push\PushSender;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingsService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OrderKit;
use Tests\Support\PushRecorder;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'));
    $this->driver = $this->kit->driver(24.7010, 46.7000);
    $this->as = fn (?Driver $driver = null) => $this->actingAsApp(($driver ?? $this->driver)->user, 'driver');

    // An accepted trip for $this->driver with one ready cash order.
    $this->onTrip = function (array $order = []): array {
        $model = $this->kit->deliveryOrder($this->kit->north, overrides: $order);
        app(Dispatcher::class)->sweep();
        $offer = DriverOffer::query()->where('driver_id', $this->driver->id)->where('status', OfferStatus::Pending)->latest('id')->firstOrFail();
        $trip = ($this->as)()->postJson("/api/v1/driver/offers/{$offer->id}/accept")->assertOk()->json('data');

        return [$trip, $model->refresh(), $offer];
    };
    $this->toCustomer = function (array $order = []): array {
        [$trip, $model] = ($this->onTrip)($order);
        ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch")->assertOk();
        ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/pickup", ['order_codes' => [$model->code]])->assertOk();
        // At the door: the phone sends where it is.
        ($this->as)()->postJson("/api/v1/driver/orders/{$model->code}/arrived", ['lat' => $model->delivery_lat, 'lng' => $model->delivery_lng])->assertOk();

        return [$trip, $model->refresh()];
    };
});

describe('access', function () {
    it('needs a driver app token', function (string $app) {
        $this->actingAsApp($this->driver->user, $app)->getJson('/api/v1/driver/me')
            ->assertForbidden()
            ->assertJsonPath('message', __('driver.errors.wrong_app'));
    })->with(['customer', 'restaurant']);

    it('rejects non-driver accounts even with a driver token', function () {
        $this->actingAsApp($this->kit->customer, 'driver')->getJson('/api/v1/driver/me')
            ->assertForbidden()
            ->assertJsonPath('message', __('driver.errors.not_driver'));
        $this->actingAsApp($this->kit->northStaff, 'driver')->getJson('/api/v1/driver/me')->assertForbidden();
    });

    it('answers 403 for a driver account without a driver profile', function () {
        $user = User::factory()->driver()->create();
        $this->actingAsApp($user, 'driver')->getJson('/api/v1/driver/me')
            ->assertForbidden()
            ->assertJsonPath('message', __('driver.errors.no_profile'));
    });

    it('needs a token', function () {
        $this->getJson('/api/v1/driver/me')->assertUnauthorized();
    });
});

describe('profile and shift', function () {
    it('shows the profile with shift, cash and location intervals', function () {
        $this->driver->forceFill(['cash_limit' => 50000])->save();
        ($this->as)()->getJson('/api/v1/driver/me')
            ->assertOk()
            ->assertJsonPath('data.id', $this->driver->id)
            ->assertJsonPath('data.status', 'available')
            ->assertJsonPath('data.cash_in_hand', 0)
            ->assertJsonPath('data.cash_limit', 50000)
            ->assertJsonPath('data.current_offer_id', null)
            ->assertJsonPath('data.current_trip_id', null)
            ->assertJsonPath('data.location_interval', ['on_trip_s' => 4, 'idle_s' => 45])
            ->assertJsonStructure(['data' => ['shift' => ['id', 'started_at', 'orders_count', 'earnings', 'cash_collected']]]);
    });

    it('opens a shift going online and closes it going offline, idempotently', function () {
        $driver = $this->kit->driver(overrides: ['status' => 'offline', 'last_seen_at' => null]);

        ($this->as)($driver)->postJson('/api/v1/driver/status', ['status' => 'online'])->assertOk()->assertJsonPath('data.status', 'available');
        ($this->as)($driver)->postJson('/api/v1/driver/status', ['status' => 'online'])->assertOk();
        expect(DriverShift::query()->where('driver_id', $driver->id)->count())->toBe(1);
        $shift = DriverShift::query()->where('driver_id', $driver->id)->sole();
        expect($shift->ended_at)->toBeNull();

        $this->travel(90)->minutes();
        ($this->as)($driver)->postJson('/api/v1/driver/status', ['status' => 'offline'])->assertOk()
            ->assertJsonPath('data.status', 'offline')
            ->assertJsonPath('data.shift', null);
        ($this->as)($driver)->postJson('/api/v1/driver/status', ['status' => 'offline'])->assertOk();

        expect($shift->refresh()->ended_at?->equalTo(CarbonImmutable::now()))->toBeTrue()
            ->and($driver->refresh()->current_shift_id)->toBeNull();

        ($this->as)($driver)->getJson('/api/v1/driver/shifts')
            ->assertOk()
            ->assertJsonPath('data.0.id', $shift->id)
            ->assertJsonPath('data.0.reconciled', false)
            ->assertJsonStructure(['data', 'links', 'meta']);
    });

    it('refuses to go offline mid-trip and to go online when deactivated', function () {
        ($this->onTrip)();
        ($this->as)()->postJson('/api/v1/driver/status', ['status' => 'offline'])
            ->assertStatus(409)
            ->assertJsonPath('errors.status.0', __('driver.errors.offline_on_trip'));

        $inactive = $this->kit->driver(overrides: ['status' => 'offline', 'active' => false]);
        ($this->as)($inactive)->postJson('/api/v1/driver/status', ['status' => 'online'])
            ->assertForbidden()
            ->assertJsonPath('message', __('driver.errors.inactive'));
    });

    it('validates the status body', function () {
        ($this->as)()->postJson('/api/v1/driver/status', [])->assertUnprocessable()->assertJsonValidationErrors('status');
        ($this->as)()->postJson('/api/v1/driver/status', ['status' => 'away'])->assertUnprocessable()->assertJsonValidationErrors('status');
    });
});

describe('locations', function () {
    it('stores a batch of points, keeps one per 30 s and moves the driver', function () {
        $now = CarbonImmutable::now();
        ($this->as)()->postJson('/api/v1/driver/locations', ['points' => [
            ['lat' => 24.7020, 'lng' => 46.7001, 'accuracy' => 6, 'speed' => 22.5, 'heading' => 12, 'battery' => 77, 'recorded_at' => $now->subSeconds(40)->toIso8601ZuluString()],
            ['lat' => 24.7025, 'lng' => 46.7001, 'heading' => 12, 'recorded_at' => $now->subSeconds(30)->toIso8601ZuluString()],
            ['lat' => 24.7030, 'lng' => 46.7002, 'heading' => 14, 'recorded_at' => $now->subSeconds(5)->toIso8601ZuluString()],
        ]])->assertOk()->assertExactJson(['data' => ['accepted' => 3, 'next_interval_s' => 45]]);

        $driver = $this->driver->refresh();
        expect(DriverLocation::query()->where('driver_id', $driver->id)->count())->toBe(2)
            ->and($driver->last_lat)->toEqual(24.7030)
            ->and($driver->last_heading)->toBe(14)
            ->and($driver->last_seen_at?->equalTo(CarbonImmutable::now()))->toBeTrue();
    });

    it('asks for the fast interval on a trip', function () {
        ($this->onTrip)();
        ($this->as)()->postJson('/api/v1/driver/locations', ['points' => [
            ['lat' => 24.7011, 'lng' => 46.7000, 'recorded_at' => CarbonImmutable::now()->toIso8601ZuluString()],
        ]])->assertOk()->assertJsonPath('data.next_interval_s', 4);
    });

    it('refuses points while offline and validates them', function () {
        Exceptions::fake();
        $offline = $this->kit->driver(overrides: ['status' => 'offline']);
        ($this->as)($offline)->postJson('/api/v1/driver/locations', ['points' => [
            ['lat' => 24.7, 'lng' => 46.7, 'recorded_at' => CarbonImmutable::now()->toIso8601ZuluString()],
        ]])->assertStatus(409);
        // An expected refusal, answered to the app: not an error to log.
        Exceptions::assertNothingReported();

        ($this->as)()->postJson('/api/v1/driver/locations', ['points' => [['lat' => 99, 'lng' => 46.7]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['points.0.lat', 'points.0.recorded_at']);
    });
});

describe('offers', function () {
    it('shows the current offer and accepts it once, idempotently', function () {
        $order = $this->kit->deliveryOrder($this->kit->north);
        app(Dispatcher::class)->sweep();

        $offer = ($this->as)()->getJson('/api/v1/driver/offers/current')
            ->assertOk()
            ->assertJsonPath('data.timeout_s', 30)
            ->assertJsonMissingPath('data.branch.phone')
            ->assertJsonMissingPath('data.stops.0.customer')
            ->assertJsonPath('data.stops.0.sequence', 1)
            ->assertJsonStructure(['data' => ['id', 'trip_id', 'expires_at', 'earnings', 'currency', 'eta_to_branch_min', 'pickup_to_drop_km', 'total_km', 'orders_count', 'cash_to_collect', 'branch' => ['name', 'brand', 'lat', 'lng'], 'stops']])
            ->json('data');
        ($this->as)()->getJson('/api/v1/driver/me')->assertJsonPath('data.current_offer_id', $offer['id']);

        $first = ($this->as)()->postJson("/api/v1/driver/offers/{$offer['id']}/accept")->assertOk()->json('data');
        $again = ($this->as)()->postJson("/api/v1/driver/offers/{$offer['id']}/accept")->assertOk()->json('data');

        expect($again['id'])->toBe($first['id'])
            ->and($first['branch']['phone'])->toBe($this->kit->north->phone)
            ->and($first['stops'][0]['customer']['phone'])->toBe($this->kit->customer->phone)
            ->and(Order::query()->find($order->id)?->status->value)->toBe('driver_assigned');
        ($this->as)()->getJson('/api/v1/driver/offers/current')->assertExactJson(['data' => null]);
        ($this->as)()->getJson('/api/v1/driver/me')->assertJsonPath('data.current_trip_id', $first['id'])->assertJsonPath('data.status', 'on_trip');
    });

    it('counts the seconds left from now, not from a clock on the phone', function () {
        $push = new PushRecorder;
        $this->app->instance(PushSender::class, $push);
        Device::query()->create(['user_id' => $this->driver->user_id, 'fcm_token' => 'driver-phone', 'platform' => 'android', 'app' => 'driver', 'locale' => 'ar']);
        $this->kit->deliveryOrder($this->kit->north);
        app(Dispatcher::class)->sweep();
        expect($push->ofType('driver.offer')[0]['expires_in_s'])->toBe('30');

        $offer = DriverOffer::query()->sole();
        $made = new OfferMade($this->driver->user_id, $offer->id, $offer->trip_id, OfferPresenter::present($offer));
        $this->travel(12)->seconds();

        ($this->as)()->getJson('/api/v1/driver/offers/current')
            ->assertOk()
            ->assertJsonPath('data.expires_in_s', 18)
            ->assertJsonPath('data.timeout_s', 30);
        // An event sent again later says what is left by then, and never less than nothing.
        expect($made->broadcastWith()['offer']['expires_in_s'])->toBe(18.0);
        $this->travel(1)->minutes();
        expect($made->broadcastWith()['offer']['expires_in_s'])->toBe(0.0);
    });

    it('shows the zone before accepting and the whole address after', function (array $address, ?string $area) {
        $this->kit->deliveryOrder($this->kit->north, overrides: ['delivery_address' => $address]);
        app(Dispatcher::class)->sweep();

        $offer = ($this->as)()->getJson('/api/v1/driver/offers/current')->assertOk()->json('data');
        expect($offer['stops'][0])->toHaveKeys(['sequence', 'lat', 'lng', 'area'])->toHaveCount(4)
            ->and($offer['stops'][0]['area'])->toBe($area);

        $stop = ($this->as)()->postJson("/api/v1/driver/offers/{$offer['id']}/accept")->assertOk()->json('data.stops.0.address');
        expect($stop['zone'])->toBe($address['zone'] ?? null)
            ->and($stop['line'])->toBe($address['street'])
            ->and($stop['building'])->toBe($address['building'])
            ->and($stop['floor'])->toBe($address['floor'] ?? null)
            ->and($stop['apartment'])->toBe($address['apartment'] ?? null);
    })->with([
        'a zone' => [['label' => 'Home', 'zone' => '66', 'street' => '840', 'building' => '25', 'floor' => '3', 'apartment' => '12'], '66'],
        'an older order with an area' => [['label' => 'Home', 'area' => 'Al Olaya', 'street' => 'Tahlia St', 'building' => '12'], 'Al Olaya'],
        'neither' => [['label' => 'Home', 'zone' => ' ', 'street' => 'Tahlia St', 'building' => '12'], null],
    ]);

    it('does not let a driver answer someone else\'s offer', function () {
        $this->kit->deliveryOrder($this->kit->north);
        app(Dispatcher::class)->sweep();
        $offer = DriverOffer::query()->sole();
        $other = $this->kit->driver(24.7300, 46.7000);

        // Someone else's offer answers like an unknown one, so offer ids can't be probed.
        ($this->as)($other)->postJson("/api/v1/driver/offers/{$offer->id}/accept")->assertNotFound();
        ($this->as)($other)->postJson("/api/v1/driver/offers/{$offer->id}/decline")->assertNotFound();
        expect($offer->refresh()->status)->toBe(OfferStatus::Pending);
        ($this->as)()->postJson('/api/v1/driver/offers/999999/accept')->assertNotFound();
    });

    it('treats a repeated decline as done', function () {
        $this->kit->deliveryOrder($this->kit->north);
        app(Dispatcher::class)->sweep();
        $offer = DriverOffer::query()->sole();

        ($this->as)()->postJson("/api/v1/driver/offers/{$offer->id}/decline")->assertOk();
        ($this->as)()->postJson("/api/v1/driver/offers/{$offer->id}/decline")->assertOk()->assertJsonPath('data.status', 'declined');
    });

    it('pushes the offer to the driver\'s devices with string data', function () {
        $push = new PushRecorder;
        $this->app->instance(PushSender::class, $push);
        Device::query()->create(['user_id' => $this->driver->user_id, 'fcm_token' => 'driver-phone', 'platform' => 'android', 'app' => 'driver', 'locale' => 'ar']);

        $this->kit->deliveryOrder($this->kit->north);
        app(Dispatcher::class)->sweep();

        $offers = $push->ofType('driver.offer');
        expect($offers)->toHaveCount(1)
            ->and($offers[0])->each->toBeString()
            ->and($offers[0]['offer_id'])->toBe((string) DriverOffer::query()->sole()->id)
            ->and($push->sent[0]['tokens'])->toBe(['driver-phone']);
    });
});

describe('trip steps', function () {
    it('hides other drivers\' trips and orders behind 404', function () {
        [$trip, $order] = ($this->onTrip)();
        $other = $this->kit->driver(24.7300, 46.7000);

        ($this->as)($other)->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch")->assertNotFound();
        ($this->as)($other)->postJson("/api/v1/driver/trips/{$trip['id']}/pickup", ['order_codes' => [$order->code]])->assertNotFound();
        ($this->as)($other)->postJson("/api/v1/driver/orders/{$order->code}/arrived")->assertNotFound();
        ($this->as)($other)->postJson("/api/v1/driver/orders/{$order->code}/deliver", ['method' => 'otp', 'otp' => '4821', 'cash_collected' => 6400])->assertNotFound();
        ($this->as)($other)->postJson("/api/v1/driver/orders/{$order->code}/fail", ['reason' => 'refused'])->assertNotFound();
        ($this->as)($other)->getJson('/api/v1/driver/trips/current')->assertExactJson(['data' => null]);
    });

    it('repeats arrived and pickup safely, and checks the pickup codes', function () {
        [$trip, $order] = ($this->onTrip)();

        ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/pickup", ['order_codes' => [$order->code]])->assertStatus(409);
        ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch")->assertOk()->assertJsonPath('data.status', 'at_branch');
        ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch")->assertOk()->assertJsonPath('data.status', 'at_branch');

        ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/pickup", ['order_codes' => ['ZZZZZZ']])
            ->assertUnprocessable()
            ->assertJsonPath('errors.order_codes.0', __('driver.errors.order_codes'));
        ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/pickup", ['order_codes' => [strtolower($order->code)]])->assertOk();
        ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/pickup", ['order_codes' => [$order->code]])->assertOk()->assertJsonPath('data.status', 'picked_up');
        $atDoor = ['lat' => $order->delivery_lat, 'lng' => $order->delivery_lng];
        ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/arrived", $atDoor)->assertOk();
        ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/arrived", $atDoor)->assertOk();
        expect($order->refresh()->status->value)->toBe('arrived')->and($order->arrived_at)->not->toBeNull();
    });

    it('waits for the kitchen before pickup', function () {
        [$trip, $order] = ($this->onTrip)();
        $second = $this->kit->deliveryOrder($this->kit->north, 24.7160, 46.7001, ['status' => 'preparing', 'ready_actual_at' => null]);
        app(TripFlow::class)->addOrder(Trip::query()->findOrFail($trip['id']), $second);
        ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/arrived-branch")->assertOk()->assertJsonPath('data.next_action', 'wait_ready');

        ($this->as)()->postJson("/api/v1/driver/trips/{$trip['id']}/pickup", ['order_codes' => [$order->code, $second->code]])
            ->assertStatus(409)
            ->assertJsonPath('errors.status.0', __('driver.errors.not_ready'));
    });
});

describe('delivery', function () {
    it('locks the code after 5 wrong tries', function () {
        [, $order] = ($this->toCustomer)();
        $deliver = fn (string $otp) => ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/deliver", ['method' => 'otp', 'otp' => $otp, 'cash_collected' => $order->total]);

        $deliver('0000')->assertUnprocessable()->assertJsonPath('errors.otp.0', trans_choice('driver.errors.otp', 4, ['left' => 4]));
        foreach (range(1, 3) as $_) {
            $deliver('0000')->assertUnprocessable();
        }
        $deliver('0000')->assertStatus(429);
        $deliver('4821')->assertStatus(429);

        $this->travel(11)->minutes();
        $deliver('4821')->assertOk()->assertJsonPath('data.status', 'completed');
        $deliver('4821')->assertOk();
        expect($order->refresh()->status->value)->toBe('delivered');
    });

    it('hands the order over without a code only where the admin turned the code off', function () {
        [, $order] = ($this->toCustomer)(['payment_method' => 'card', 'payment_status' => 'authorized']);
        $handOver = fn () => ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/deliver", ['method' => 'handed']);

        // On by default: the driver must ask for the code.
        ($this->as)()->getJson('/api/v1/driver/trips/current')->assertOk()->assertJsonPath('data.stops.0.requires_code', true);
        $handOver()->assertUnprocessable()->assertJsonPath('errors.otp.0', __('driver.errors.code_required'));

        app(SettingsService::class)->set('delivery.require_code', false, SettingLevel::Branch, $order->branch_id);

        ($this->as)()->getJson('/api/v1/driver/trips/current')->assertOk()->assertJsonPath('data.stops.0.requires_code', false);
        $this->actingAsApp($order->customer->user, 'customer')->getJson("/api/v1/orders/{$order->code}")
            ->assertOk()
            ->assertJsonPath('data.delivery.code', null);
        $handOver()->assertOk()->assertJsonPath('data.status', 'completed');
        expect($order->refresh()->status->value)->toBe('delivered')
            ->and($order->proof_method)->toBe('handed');
    });

    it('takes a photo as proof and stores it', function () {
        Storage::fake('local');
        Storage::fake('public');
        [, $order] = ($this->toCustomer)(['payment_method' => 'card', 'payment_status' => 'authorized']);

        ($this->as)()->post("/api/v1/driver/orders/{$order->code}/deliver", ['method' => 'photo'], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('photo');
        ($this->as)()->post("/api/v1/driver/orders/{$order->code}/deliver", [
            'method' => 'photo', 'photo' => UploadedFile::fake()->image('door.jpg', 800, 600),
        ], ['Accept' => 'application/json'])->assertOk();

        $order->refresh();
        expect($order->proof_method)->toBe('photo')
            ->and($order->proof_photo_path)->toBe("proofs/{$order->company_id}/{$order->code}.jpg")
            ->and($order->cash_collected)->toBeNull();
        Storage::disk('local')->assertExists($order->proof_photo_path);
        Storage::disk('public')->assertMissing($order->proof_photo_path);
    });

    it('records cash on a cash order and refuses it on a card order', function () {
        [, $order] = ($this->toCustomer)();
        ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/deliver", ['method' => 'otp', 'otp' => '4821'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.cash_collected.0', __('driver.errors.cash_required'));
        ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/deliver", ['method' => 'otp', 'otp' => '4821', 'cash_collected' => 6500])->assertOk();

        $driver = $this->driver->refresh();
        expect($driver->cash_in_hand)->toBe(6500)
            ->and($driver->currentShift?->cash_collected)->toBe(6500);
        ($this->as)()->getJson('/api/v1/driver/cash')
            ->assertOk()
            ->assertJsonPath('data.cash_in_hand', 6500)
            ->assertJsonPath('data.ledger.0.type', 'cod_collected')
            ->assertJsonPath('data.ledger.0.amount', 6500)
            ->assertJsonPath('data.ledger.0.balance_after', 6500)
            ->assertJsonPath('data.ledger.0.order_code', $order->code);
    });

    it('refuses cash on a card order', function () {
        [, $order] = ($this->toCustomer)(['payment_method' => 'card', 'payment_status' => 'authorized']);
        ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/deliver", ['method' => 'otp', 'otp' => '4821', 'cash_collected' => 100])
            ->assertUnprocessable()
            ->assertJsonPath('errors.cash_collected.0', __('driver.errors.cash_not_allowed'));
    });

    it('records a failed delivery and frees the driver', function () {
        [$trip, $order] = ($this->toCustomer)();
        ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/fail", ['reason' => 'nope'])->assertUnprocessable();
        ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/fail", ['reason' => 'customer_unreachable', 'note' => 'Called 3 times'])
            ->assertOk()
            ->assertJsonPath('data.status', 'completed');
        ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/fail", ['reason' => 'customer_unreachable'])->assertOk();

        expect($order->refresh()->status->value)->toBe('failed_delivery')
            ->and($order->failed_reason)->toBe('customer_unreachable')
            ->and($this->driver->refresh()->status->value)->toBe('available')
            ->and($this->driver->cash_in_hand)->toBe(0);
    });
});

it('lets HQ hand in a driver\'s cash', function () {
    [, $order] = ($this->toCustomer)();
    ($this->as)()->postJson("/api/v1/driver/orders/{$order->code}/deliver", ['method' => 'otp', 'otp' => '4821', 'cash_collected' => 6400])->assertOk();
    $admin = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create();
    $shift = $this->driver->refresh()->currentShift;

    app(CashLedger::class)->handIn($shift, 6400, $admin, 'Evening hand-in');

    expect($this->driver->refresh()->cash_in_hand)->toBe(0)
        ->and($shift->refresh()->cash_handed_in)->toBe(6400);
    ($this->as)()->getJson('/api/v1/driver/cash')
        ->assertJsonPath('data.ledger.0.type', 'handed_in')
        ->assertJsonPath('data.ledger.0.amount', -6400)
        ->assertJsonPath('data.ledger.0.balance_after', 0);
});
