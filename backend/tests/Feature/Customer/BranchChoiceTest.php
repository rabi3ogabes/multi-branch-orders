<?php

use App\Domain\Branches\Enums\BranchStatus;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->now = CarbonImmutable::parse('2026-12-17 10:00:00', 'UTC');
    $this->travelTo($this->now);
    $this->kit = OrderKit::build();
});

function storefrontAt(array $point, ?int $branchId = null): TestResponse
{
    $query = http_build_query(array_filter(['lat' => $point['lat'] ?? null, 'lng' => $point['lng'] ?? null, 'branch_id' => $branchId]));

    return test()->withHeader('Accept-Language', 'en')->getJson('/api/v1/brands/burger-house/storefront?'.$query)->assertOk();
}

it('lists the brand’s branches nearest first and says why the serving one was picked', function () {
    $response = storefrontAt(OrderKit::HOME)
        ->assertJsonPath('data.picked', 'delivery')
        ->assertJsonPath('data.branch.id', $this->kit->north->id)
        ->assertJsonPath('data.branches.0.id', $this->kit->north->id)
        ->assertJsonPath('data.branches.1.id', $this->kit->south->id)
        ->assertJsonPath('data.branches.0.delivers', true);

    expect($response->json('data.branches.0.distance_km'))->toBeLessThan($response->json('data.branches.1.distance_km'));

    // Nobody delivers out there: the nearest open branch serves pickup.
    storefrontAt(OrderKit::FAR)
        ->assertJsonPath('data.picked', 'nearest')
        ->assertJsonPath('data.delivery.available', false)
        ->assertJsonPath('data.branches.0.delivers', false);

    // No point to measure from.
    storefrontAt([])->assertJsonPath('data.picked', 'first');
});

it('serves the branch the customer chose, delivering only if it reaches them', function () {
    storefrontAt(OrderKit::HOME, $this->kit->south->id)
        ->assertJsonPath('data.picked', 'chosen')
        ->assertJsonPath('data.branch.id', $this->kit->south->id)
        ->assertJsonPath('data.menu.branch_id', $this->kit->south->id)
        ->assertJsonPath('data.delivery.available', true)
        ->assertJsonPath('data.pickup.available', true);

    storefrontAt(OrderKit::FAR, $this->kit->south->id)
        ->assertJsonPath('data.branch.id', $this->kit->south->id)
        ->assertJsonPath('data.delivery.available', false);
});

it('shows a closed branch as closed in the list, and ignores another brand’s branch', function () {
    $this->kit->south->update(['status' => BranchStatus::Paused, 'paused_until' => $this->now->addMinutes(30)]);

    $south = collect(storefrontAt(OrderKit::HOME)->json('data.branches'))->firstWhere('id', $this->kit->south->id);
    expect($south['status'])->toBe('closed')
        ->and($south['opens_at'])->not->toBeNull();

    storefrontAt(OrderKit::HOME, 999999)
        ->assertJsonPath('data.picked', 'delivery')
        ->assertJsonPath('data.branch.id', $this->kit->north->id);
});
