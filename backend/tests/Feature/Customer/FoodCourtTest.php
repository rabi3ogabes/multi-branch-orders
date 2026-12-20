<?php

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Support\OpeningHours;
use App\Domain\Customers\Models\Customer;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Models\Rating;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->now = CarbonImmutable::parse('2026-12-17 10:00:00', 'UTC');
    $this->travelTo($this->now);
    $this->kit = OrderKit::build();

    // A slow kitchen on the south side: also delivers HOME, but later.
    $this->slow = Brand::factory()->for($this->kit->company)->create(['slug' => 'slow-grill', 'name_en' => 'Slow Grill']);
    $this->slowBranch = Branch::factory()->for($this->slow)->at(24.6700, 46.7000, 6)->create()->refresh();
    $category = Category::factory()->for($this->slow)->create();
    Product::factory()->create(['category_id' => $category->id, 'prep_minutes' => 40]);

    // Covers HOME but is closed for two more hours.
    $this->closed = Brand::factory()->for($this->kit->company)->create(['slug' => 'night-owl', 'name_en' => 'Night Owl']);
    $this->closedBranch = Branch::factory()->for($this->closed)->at(24.7050, 46.7010, 4)->create([
        'status' => BranchStatus::Closed, 'paused_until' => $this->now->addHours(2),
    ])->refresh();

    // Far away: never in HOME's food court.
    $far = Brand::factory()->for($this->kit->company)->create(['slug' => 'far-away']);
    Branch::factory()->for($far)->at(24.9500, 46.9000, 3)->create();
});

it('lists open brands by ETA, then closed ones with their opening time', function () {
    $response = $this->getJson('/api/v1/foodcourt?lat='.OrderKit::HOME['lat'].'&lng='.OrderKit::HOME['lng'])
        ->assertOk()
        ->assertJsonPath('meta.covered', true)
        ->assertJsonCount(3, 'data');

    expect(collect($response->json('data'))->pluck('brand.slug')->all())->toBe(['burger-house', 'slow-grill', 'night-owl']);

    $response
        ->assertJsonPath('data.0.branch.id', $this->kit->north->id)
        ->assertJsonPath('data.0.branch.status', 'open')
        ->assertJsonPath('data.0.open', true)
        ->assertJsonPath('data.0.opens_at', null)
        ->assertJsonPath('data.0.delivery_fee', 700)
        ->assertJsonPath('data.0.min_order', 0)
        ->assertJsonPath('data.0.currency', 'SAR')
        ->assertJsonPath('data.0.brand.cover_url', null)
        ->assertJsonPath('data.0.brand.colors.primary', '#D98A1F')
        ->assertJsonPath('data.2.open', false)
        ->assertJsonPath('data.2.eta_min', null)
        ->assertJsonPath('data.2.branch.status', 'closed')
        ->assertJsonPath('data.2.opens_at', $this->now->addHours(2)->toIso8601ZuluString());

    expect($response->json('data.0.eta_min'))->toBeLessThan($response->json('data.1.eta_min'))
        ->and($response->json('data.0.branch.distance_km'))->toBeLessThan(1.0);
});

it('picks the brand branch with the lowest routing score', function () {
    // North's kitchen is full: south wins despite the distance.
    $this->kit->north->update(['max_parallel_orders' => 1]);
    $this->kit->order($this->kit->north, ['status' => 'preparing']);

    $this->getJson('/api/v1/foodcourt?lat='.OrderKit::HOME['lat'].'&lng='.OrderKit::HOME['lng'])
        ->assertOk()
        ->assertJsonPath('data.0.brand.slug', 'burger-house')
        ->assertJsonPath('data.0.branch.id', $this->kit->south->id);
});

it('reports an uncovered point', function () {
    $this->getJson('/api/v1/foodcourt?lat='.OrderKit::FAR['lat'].'&lng='.OrderKit::FAR['lng'])
        ->assertOk()->assertJsonPath('meta.covered', false)->assertJsonCount(0, 'data');

    $this->getJson('/api/v1/foodcourt')->assertUnprocessable()->assertJsonValidationErrors(['lat', 'lng']);
});

it('serves a storefront with the delivering branch and its menu', function () {
    $this->withHeader('Accept-Language', 'en')
        ->getJson('/api/v1/brands/burger-house/storefront?lat='.OrderKit::HOME['lat'].'&lng='.OrderKit::HOME['lng'])
        ->assertOk()
        ->assertJsonPath('data.brand.slug', 'burger-house')
        ->assertJsonPath('data.branch.id', $this->kit->north->id)
        ->assertJsonPath('data.branch.location.lat', 24.7)
        ->assertJsonPath('data.branch.opens_at', null)
        ->assertJsonPath('data.delivery.available', true)
        ->assertJsonPath('data.delivery.delivery_fee', 700)
        ->assertJsonPath('data.pickup.available', true)
        ->assertJsonPath('data.currency', 'SAR')
        ->assertJsonPath('data.menu.branch_id', $this->kit->north->id)
        ->assertJsonPath('data.menu.categories.0.products.0.name', 'Classic Burger');
});

it('shows a branch outside its opening hours as closed, with when it opens', function () {
    // Thursday 10:00 UTC; both Burger House branches open on Mondays only.
    $hours = array_fill_keys(OpeningHours::DAYS, []);
    $hours['mon'] = [['09:00', '17:00']];
    $this->kit->north->update(['opening_hours' => $hours]);
    $this->kit->south->update(['opening_hours' => $hours]);

    $storefront = $this->getJson('/api/v1/brands/burger-house/storefront?lat='.OrderKit::HOME['lat'].'&lng='.OrderKit::HOME['lng'])
        ->assertOk()
        ->assertJsonPath('data.branch.status', 'closed')
        ->assertJsonPath('data.delivery.available', false)
        ->assertJsonPath('data.pickup.available', false);
    expect($storefront->json('data.branch.opens_at'))->not->toBeNull();

    $entry = collect($this->getJson('/api/v1/foodcourt?lat='.OrderKit::HOME['lat'].'&lng='.OrderKit::HOME['lng'])->json('data'))
        ->firstWhere('brand.slug', 'burger-house');
    expect($entry['open'])->toBeFalse()
        ->and($entry['branch']['status'])->toBe('closed')
        ->and($entry['opens_at'])->not->toBeNull();
});

it('shows a branch whose kitchen is too full as paused', function () {
    foreach ([$this->kit->north, $this->kit->south] as $branch) {
        $branch->update(['max_parallel_orders' => 1]);
        $this->kit->order($branch, ['status' => 'preparing']);
        $this->kit->order($branch, ['status' => 'preparing']);
    }

    $this->getJson('/api/v1/brands/burger-house/storefront?lat='.OrderKit::HOME['lat'].'&lng='.OrderKit::HOME['lng'])
        ->assertOk()
        ->assertJsonPath('data.branch.status', 'paused')
        ->assertJsonPath('data.delivery.available', false);
});

it('serves the storefront for pickup without a location or outside the zones', function () {
    $this->getJson('/api/v1/brands/burger-house/storefront')
        ->assertOk()
        ->assertJsonPath('data.delivery.available', false)
        ->assertJsonPath('data.delivery.eta_min', null)
        ->assertJsonPath('data.branch.id', $this->kit->north->id)
        ->assertJsonPath('data.branch.distance_km', null)
        ->assertJsonPath('data.pickup.available', true);

    // North closed: the first open branch is south.
    $this->kit->north->update(['status' => BranchStatus::Paused, 'paused_until' => $this->now->addMinutes(30)]);
    $this->getJson('/api/v1/brands/burger-house/storefront?lat='.OrderKit::FAR['lat'].'&lng='.OrderKit::FAR['lng'])
        ->assertOk()
        ->assertJsonPath('data.delivery.available', false)
        ->assertJsonPath('data.branch.id', $this->kit->south->id);
});

it('shows a closed brand’s branch with its opening time', function () {
    $this->getJson('/api/v1/brands/night-owl/storefront?lat='.OrderKit::HOME['lat'].'&lng='.OrderKit::HOME['lng'])
        ->assertOk()
        ->assertJsonPath('data.delivery.available', false)
        ->assertJsonPath('data.pickup.available', false)
        ->assertJsonPath('data.branch.id', $this->closedBranch->id)
        ->assertJsonPath('data.branch.opens_at', $this->now->addHours(2)->toIso8601ZuluString());
});

it('answers 404 for an unknown or inactive brand', function () {
    $this->getJson('/api/v1/brands/nope/storefront')->assertNotFound();

    $this->slow->update(['is_active' => false]);
    $this->getJson('/api/v1/brands/slow-grill/storefront')->assertNotFound();
});

it('gives each brand its food rating, and none to a brand nobody has rated', function () {
    $customer = Customer::for($this->kit->customer);
    foreach ([5, 4, 4] as $stars) {
        $order = $this->kit->order($this->kit->north, ['type' => 'pickup', 'delivered_at' => $this->now->subHour()]);
        Rating::query()->create([
            'order_id' => $order->id, 'customer_id' => $customer->id, 'company_id' => $this->kit->company->id,
            'branch_id' => $this->kit->north->id, 'food_stars' => $stars,
        ]);
    }

    $response = $this->getJson('/api/v1/foodcourt?lat='.OrderKit::HOME['lat'].'&lng='.OrderKit::HOME['lng'])->assertOk();
    $bySlug = collect($response->json('data'))->keyBy('brand.slug');

    expect($bySlug['burger-house']['rating'])->toBe(['average' => 4.3, 'count' => 3])
        ->and($bySlug['slow-grill']['rating'])->toBeNull();
});
