<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Models\CartSnapshot;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->body = fn (array $over = []) => ['brand_slug' => 'burger-house', 'branch_id' => $this->kit->north->id, 'items' => $this->kit->cart(), 'subtotal' => OrderKit::CART_SUBTOTAL, 'currency' => 'SAR', ...$over];
    $this->put = fn (array $body) => $this->actingAsApp($this->kit->customer, 'customer')->putJson('/api/v1/me/cart', $body);
});

it('keeps one cart snapshot per customer and brand', function () {
    ($this->put)(($this->body)())->assertNoContent();
    ($this->put)(($this->body)(['subtotal' => 999, 'branch_id' => null]))->assertNoContent();

    $snapshot = CartSnapshot::query()->sole();
    expect($snapshot->customer_id)->toBe(Customer::for($this->kit->customer)->id)
        ->and($snapshot->brand_id)->toBe($this->kit->brand->id)
        ->and($snapshot->branch_id)->toBeNull()
        ->and($snapshot->subtotal)->toBe(999)
        ->and($snapshot->units())->toBe(3);
});

it('clears the snapshot on an empty cart, on DELETE and when the order is placed', function () {
    ($this->put)(($this->body)())->assertNoContent();
    ($this->put)(($this->body)(['items' => []]))->assertNoContent();
    expect(CartSnapshot::query()->count())->toBe(0);

    ($this->put)(($this->body)())->assertNoContent();
    $this->actingAsApp($this->kit->customer, 'customer')->deleteJson('/api/v1/me/cart')->assertNoContent();
    expect(CartSnapshot::query()->count())->toBe(0);

    ($this->put)(($this->body)())->assertNoContent();
    $this->actingAsApp($this->kit->customer, 'customer')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $this->kit->delivery())
        ->assertCreated();
    expect(CartSnapshot::query()->count())->toBe(0);
});

it('rejects a branch of another brand, an unknown brand, and other apps', function () {
    $otherBrand = Brand::factory()->for($this->kit->company)->create();
    $otherBranch = Branch::factory()->for($otherBrand)->at(24.7, 46.7, 5)->create();
    ($this->put)(($this->body)(['branch_id' => $otherBranch->id]))->assertUnprocessable();
    ($this->put)(($this->body)(['brand_slug' => 'nope']))->assertUnprocessable();
    $this->actingAsApp($this->kit->northStaff, 'restaurant')->putJson('/api/v1/me/cart', ($this->body)())->assertForbidden();
});

it('needs a signed-in customer', function () {
    $this->putJson('/api/v1/me/cart', ($this->body)())->assertUnauthorized();
});
