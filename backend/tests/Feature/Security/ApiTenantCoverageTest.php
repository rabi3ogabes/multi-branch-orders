<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Customers\Models\Address;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\Vehicle;
use App\Domain\Dispatch\Dispatcher;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Drivers\Models\DriverOffer;
use App\Domain\Identity\Enums\Role;
use App\Domain\Loyalty\Rewards\LoyaltyReward;
use App\Domain\Loyalty\Rewards\RewardKind;
use App\Domain\Orders\Models\Order;
use App\Http\Middleware\EnsureClientApp;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

/*
| Every signed-in API route that names a tenant record in its path (a
| branch, an order, an address, an offer, a trip) is called by someone who
| must not reach that record: another branch's staff, staff of another
| company, another customer, another driver. Each must answer 403 or 404.
| Routes are read from the router, so a new route is covered automatically;
| a route with a parameter this file does not know fails until it is added.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-16 08:00:00', 'UTC'));
    $kit = $this->kit = OrderKit::build();

    // The records under attack: a north order of $kit->customer with a
    // driver on the trip, and $kit->customer's saved address.
    $this->driver = $kit->driver(24.7010, 46.7000);
    $this->order = $kit->deliveryOrder($kit->north);
    app(Dispatcher::class)->sweep();
    $this->offer = DriverOffer::query()->where('driver_id', $this->driver->id)->where('status', OfferStatus::Pending)->latest('id')->firstOrFail();
    $this->trip = $this->actingAsApp($this->driver->user, 'driver')
        ->postJson("/api/v1/driver/offers/{$this->offer->id}/accept")->assertOk()->json('data');
    $this->address = Address::query()->create(['customer_id' => Customer::for($kit->customer)->id, 'label' => 'Home', 'lat' => 24.7, 'lng' => 46.7]);
    $this->vehicle = Vehicle::query()->create(['customer_id' => Customer::for($kit->customer)->id, 'plate' => '123456', 'color' => 'White']);

    // Outsiders.
    $otherCompany = Company::factory()->create();
    $otherBranch = Branch::factory()->for(Brand::factory()->for($otherCompany))->create();
    $this->foreignStaff = User::factory()->staff(Role::BranchManager, $otherCompany->id)->create()->refresh();
    $this->foreignStaff->branches()->attach($otherBranch, ['role' => Role::BranchManager->value]);
    // A reward of another company: no customer of this one may claim it.
    $this->reward = LoyaltyReward::query()->create([
        'company_id' => $otherCompany->id, 'kind' => RewardKind::Amount, 'value' => 1000,
        'name_en' => 'QAR 10 off', 'name_ar' => 'خصم 10 ريال', 'points' => 1,
    ]);
    $this->otherDriver = $kit->driver(24.7020, 46.7000);
    freshRequest();
});

/** As in production, every request starts with no signed-in user and a fresh tenant context. */
function freshRequest(): void
{
    app()->forgetInstance('auth');
    app()->forgetScopedInstances();
}

/**
 * Signed-in /api routes with a path parameter.
 *
 * @return list<RoutingRoute>
 */
function tenantRoutes(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $r) => str_starts_with($r->uri(), 'api/v1/') && str_contains($r->uri(), '{')
            && in_array('auth:sanctum', $r->gatherMiddleware(), true))
        ->values()
        ->all();
}

/** The client app a route requires (EnsureClientApp), null when any app may call it. */
function requiredApp(RoutingRoute $route): ?string
{
    foreach ($route->gatherMiddleware() as $middleware) {
        if (is_string($middleware) && str_starts_with($middleware, EnsureClientApp::class.':')) {
            return substr($middleware, strlen(EnsureClientApp::class) + 1);
        }
    }

    return null;
}

it('finds the tenant routes to check', function () {
    expect(count(tenantRoutes()))->toBeGreaterThanOrEqual(15);
});

it('answers 403 or 404 to everyone outside the record\'s tenant', function () {
    $values = [
        'branch' => (string) $this->kit->north->id,
        'order' => $this->order->code,
        'code' => $this->order->code,
        'address' => (string) $this->address->id,
        'vehicle' => (string) $this->vehicle->id,
        'offer' => (string) $this->offer->id,
        'trip' => (string) $this->trip['id'],
        'reward' => (string) $this->reward->id,
    ];
    $outsiders = [
        'restaurant' => ['another branch' => $this->kit->southStaff, 'another company' => $this->foreignStaff],
        'customer' => ['another customer' => $this->kit->otherCustomer],
        'driver' => ['another driver' => $this->otherDriver->user],
    ];
    $checked = 0;

    $fill = function (RoutingRoute $route, array $with): string {
        $uri = $route->uri();
        foreach ($route->parameterNames() as $name) {
            expect(array_key_exists($name, $with))->toBeTrue("Unknown route parameter {{$name}} in {$uri}: add it to this test");
            $uri = (string) preg_replace('/\{'.$name.'(:[^}]+)?\}/', $with[$name], $uri);
        }

        return $uri;
    };
    $missing = ['branch' => '999999', 'order' => 'ZZZZZZ', 'code' => 'ZZZZZZ', 'address' => '999999', 'vehicle' => '999999', 'offer' => '999999', 'trip' => '999999', 'reward' => '999999'];

    foreach (tenantRoutes() as $route) {
        $uri = $fill($route, $values);
        $method = collect($route->methods())->reject(fn (string $m) => $m === 'HEAD')->first();
        $app = requiredApp($route);

        foreach ($app === null ? ['customer' => $outsiders['customer'], 'restaurant' => $outsiders['restaurant']] : [$app => $outsiders[$app]] as $asApp => $users) {
            foreach ($users as $label => $user) {
                freshRequest();
                $status = $this->actingAsApp($user, $asApp)->json($method, '/'.$uri)->status();

                // An empty body may fail validation first. That is fine only when
                // a record that does not exist fails the same way: no oracle.
                if ($status === 422) {
                    freshRequest();
                    $unknown = $this->actingAsApp($user, $asApp)->json($method, '/'.$fill($route, $missing))->status();
                    expect($unknown)->toBe(422, "{$method} /{$uri} as {$label} validates before checking ownership, so 422 vs {$unknown} reveals which records exist");
                } else {
                    expect($status)->toBeIn([403, 404], "{$method} /{$uri} as {$label} ({$asApp} app) answered {$status}");
                }
                $checked++;
            }
        }
    }

    expect($checked)->toBeGreaterThanOrEqual(20);

    // Nothing changed hands on the way.
    expect(Order::query()->find($this->order->id)->status->value)->toBe($this->order->refresh()->status->value)
        ->and(Address::query()->whereKey($this->address->id)->exists())->toBeTrue()
        ->and(Vehicle::query()->whereKey($this->vehicle->id)->exists())->toBeTrue();
});

it('lets the rightful owners through, so the 404s above are not a broken route', function () {
    $this->actingAsApp($this->kit->customer, 'customer')->getJson("/api/v1/orders/{$this->order->code}")->assertOk();
    freshRequest();
    $this->actingAsApp($this->kit->northStaff, 'restaurant')->getJson("/api/v1/branches/{$this->kit->north->id}/orders")->assertOk();
    freshRequest();
    $this->actingAsApp($this->driver->user, 'driver')->postJson("/api/v1/driver/trips/{$this->trip['id']}/arrived-branch")->assertOk();
});
