<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Loyalty\LoyaltySettings;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->loyalty = app(LoyaltyService::class);
    $this->customer = Customer::for($this->kit->customer);
    $this->give = function (int $points): Customer {
        $this->loyalty->append($this->customer, $this->kit->company->id, null, LedgerType::Adjustment, $points, 'test');

        return $this->customer->refresh();
    };
    $this->quote = fn (?Customer $customer, int $subtotal, int $requested, int $other = 0) => $this->loyalty
        ->quote($customer, $this->kit->company->id, $this->kit->brand->id, $subtotal, $requested, $other);
});

it('reads the platform defaults', function () {
    $settings = LoyaltySettings::forBrand($this->kit->company->id, $this->kit->brand->id);

    expect($settings->enabled)->toBeTrue()
        ->and($settings->pointsPerUnit)->toBe(1)
        ->and($settings->pointValue)->toBe(5)
        ->and($settings->maxRedeemPercent)->toBe(50)
        ->and($settings->minRedeemPoints)->toBe(100)
        ->and($settings->referrerPoints)->toBe(500)
        ->and($settings->refereePoints)->toBe(250)
        ->and($settings->pointsFor(6499))->toBe(64)
        ->and($settings->capFor(6000))->toBe(600);
});

it('caps redeemed points by the balance, the request and the share of the subtotal', function () {
    ($this->give)(1240);

    // 50% of 60.00 = 30.00 = 600 points.
    $quote = ($this->quote)($this->customer, 6000, 5000);
    expect($quote->toArray())->toBe([
        'enabled' => true, 'balance' => 1240, 'point_value' => 5, 'max_points' => 600, 'applied_points' => 600, 'discount' => 3000,
    ]);

    expect(($this->quote)($this->customer, 6000, 250)->appliedPoints)->toBe(250)
        ->and(($this->quote)($this->customer, 100000, 5000)->appliedPoints)->toBe(1240)
        // Points never pay for what a coupon already took off.
        ->and(($this->quote)($this->customer, 6000, 5000, 4500)->appliedPoints)->toBe(300);
});

it('uses no points below the minimum, when disabled or for guests', function () {
    ($this->give)(1240);

    expect(($this->quote)($this->customer, 6000, 99)->appliedPoints)->toBe(0)
        // 50% of 15.00 is 150 points; fine. 50% of 1.50 is 15 points: below the minimum.
        ->and(($this->quote)($this->customer, 1500, 500)->appliedPoints)->toBe(150)
        ->and(($this->quote)($this->customer, 150, 500)->toArray())->toMatchArray(['max_points' => 0, 'applied_points' => 0]);

    $guest = ($this->quote)(null, 6000, 500);
    expect($guest->toArray())->toMatchArray(['enabled' => true, 'balance' => 0, 'max_points' => 0, 'applied_points' => 0, 'discount' => 0]);

    $this->kit->setting('loyalty.enabled', false);
    expect(($this->quote)($this->customer, 6000, 500)->toArray())->toMatchArray(['enabled' => false, 'balance' => 1240, 'applied_points' => 0, 'discount' => 0]);
});

it('keeps the cached balance in step with the ledger and never below zero', function () {
    ($this->give)(300);
    $entry = $this->loyalty->append($this->customer->refresh(), $this->kit->company->id, null, LedgerType::Adjustment, -500, 'too much');

    expect($entry->points)->toBe(-300)
        ->and($entry->balance_after)->toBe(0)
        ->and($this->customer->refresh()->points)->toBe(0)
        ->and($this->loyalty->append($this->customer, $this->kit->company->id, null, LedgerType::Adjustment, -10, null))->toBeNull()
        ->and((int) LoyaltyEntry::query()->where('customer_id', $this->customer->id)->sum('points'))->toBe(0);
});

it('earns once per delivered order and reverses what an order still holds', function () {
    $order = $this->kit->order($this->kit->north, ['subtotal' => 6499]);

    expect($this->loyalty->earn($order)?->points)->toBe(64)
        ->and($this->loyalty->earn($order))->toBeNull()
        ->and($this->customer->refresh()->points)->toBe(64);

    expect($this->loyalty->reverse($order, 'refunded')?->points)->toBe(-64)
        ->and($this->loyalty->reverse($order, 'refunded'))->toBeNull()
        ->and($this->customer->refresh()->points)->toBe(0);
});
