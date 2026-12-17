<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\LoyaltyTiers;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Loyalty\PointsExpiry;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-20 12:00:00');
    $this->kit = OrderKit::build();
    $this->kit->customer->forceFill(['locale' => 'en'])->save();
    $this->customer = Customer::for($this->kit->customer);
    $this->delivered = fn (int $subtotal, string $at) => $this->kit->order($this->kit->north, [
        'subtotal' => $subtotal, 'total' => $subtotal, 'delivered_at' => CarbonImmutable::parse($at), 'created_at' => CarbonImmutable::parse($at),
    ]);
    $this->entry = fn (LedgerType $type, int $points, string $at) => LoyaltyEntry::query()->create([
        'customer_id' => $this->customer->id, 'company_id' => $this->kit->company->id, 'type' => $type,
        'points' => $points, 'balance_after' => 0, 'created_at' => CarbonImmutable::parse($at),
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('sets the tier from the last 12 months of delivered spend', function () {
    ($this->delivered)(200000, '2026-03-01');   // 2,000 points
    ($this->delivered)(150000, '2026-11-01');   // 1,500 points
    ($this->delivered)(900000, '2025-10-01');   // too old
    $this->kit->order($this->kit->north, ['status' => 'cancelled_by_customer', 'subtotal' => 900000, 'created_at' => CarbonImmutable::now()]);

    expect(app(LoyaltyTiers::class)->recompute($this->customer)->value)->toBe('gold')
        ->and($this->customer->refresh()->tier_points)->toBe(3500);

    // A year on, the March order has dropped out.
    CarbonImmutable::setTestNow('2027-03-02 12:00:00');
    expect(app(LoyaltyTiers::class)->recompute($this->customer)->value)->toBe('silver');

    $this->artisan('loyalty:nightly')->assertSuccessful();
});

it('moves up a tier on delivery and earns at the tier rate', function () {
    ($this->delivered)(290000, '2026-12-01');
    app(LoyaltyTiers::class)->recompute($this->customer);
    expect($this->customer->refresh()->tier)->toBe('silver');

    $order = $this->kit->order($this->kit->north, ['type' => 'pickup', 'status' => 'ready', 'subtotal' => 20000, 'total' => 20000, 'delivered_at' => null]);
    app(OrderStateMachine::class)->transition($order, OrderStatus::Delivered, Actor::system());

    // Earned as silver (1.25 × 200 = 250), then 3,100 qualifying points make gold.
    expect(LoyaltyEntry::query()->where('type', LedgerType::Earn)->sole()->points)->toBe(250)
        ->and($this->customer->refresh()->tier)->toBe('gold');
});

it('gives gold customers a free delivery a month at checkout', function () {
    $this->customer->forceFill(['tier' => 'gold', 'tier_points' => 3000])->save();

    $this->actingAsApp($this->kit->customer, 'customer')->postJson('/api/v1/orders/quote', $this->kit->delivery())
        ->assertOk()
        ->assertJsonPath('data.money.delivery_fee', 0)
        ->assertJsonPath('data.free_delivery', 'perk')
        ->assertJsonPath('data.coupon', null);

    $this->actingAsApp($this->kit->customer, 'customer')
        ->withHeader('Idempotency-Key', (string) Str::uuid())
        ->postJson('/api/v1/orders', $this->kit->delivery())
        ->assertCreated()->assertJsonPath('data.money.delivery_fee', 0);

    $this->actingAsApp($this->kit->customer, 'customer')->postJson('/api/v1/orders/quote', $this->kit->delivery())
        ->assertOk()->assertJsonPath('data.money.delivery_fee', 700)->assertJsonPath('data.free_delivery', null);

    CarbonImmutable::setTestNow('2027-01-01 00:30:00');
    $this->actingAsApp($this->kit->customer, 'customer')->postJson('/api/v1/orders/quote', $this->kit->delivery())
        ->assertOk()->assertJsonPath('data.free_delivery', 'perk');
});

it('expires the oldest unspent points first, once', function () {
    $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::parse('2025-11-01')]);
    ($this->entry)(LedgerType::Earn, 300, '2025-11-01 10:00');
    ($this->entry)(LedgerType::Earn, 200, '2026-06-01 10:00');
    ($this->entry)(LedgerType::Redeem, -100, '2026-07-01 10:00');
    $this->customer->forceFill(['points' => 400])->save();

    // 300 old points less the 100 spent since.
    expect(app(PointsExpiry::class)->run())->toBe(200)
        ->and($this->customer->refresh()->points)->toBe(200)
        ->and(LoyaltyEntry::query()->where('type', LedgerType::Expire)->sole()->points)->toBe(-200)
        ->and(app(PointsExpiry::class)->run())->toBe(0);

    // The June points are next, on 1 June 2027.
    expect(app(PointsExpiry::class)->next($this->customer, CarbonImmutable::parse('2027-05-15')))
        ->toMatchArray(['points' => 200])
        ->and(app(PointsExpiry::class)->next($this->customer))->toBeNull();
});

it('keeps points forever when expiry is off', function () {
    app(SettingsService::class)->set('loyalty.points_expire_months', 0, SettingLevel::Company, $this->kit->company->id);
    $this->kit->order($this->kit->north);
    ($this->entry)(LedgerType::Earn, 300, '2020-01-01 10:00');
    $this->customer->forceFill(['points' => 300])->save();

    expect(app(PointsExpiry::class)->run())->toBe(0)->and($this->customer->refresh()->points)->toBe(300);
});

it('shows the tier, progress and points about to expire in the wallet', function () {
    $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::parse('2025-12-30')]);
    ($this->entry)(LedgerType::Earn, 120, '2025-12-30 10:00');
    $this->customer->forceFill(['points' => 120, 'tier' => 'silver', 'tier_points' => 2000])->save();

    $this->actingAsApp($this->kit->customer, 'customer')->getJson('/api/v1/me/loyalty')
        ->assertOk()
        ->assertJsonPath('data.tier.key', 'silver')
        ->assertJsonPath('data.tier.name', 'Silver')
        ->assertJsonPath('data.tier.multiplier', 1.25)
        ->assertJsonPath('data.tier.min_points', 1000)
        ->assertJsonPath('data.tier.next.key', 'gold')
        ->assertJsonPath('data.tier.next.min_points', 3000)
        ->assertJsonPath('data.tier.next.points_needed', 1000)
        ->assertJsonPath('data.tier.next.progress', 0.5)
        ->assertJsonPath('data.expiring.points', 120)
        ->assertJsonPath('data.expiring.at', '2026-12-30T10:00:00Z')
        ->assertJsonStructure(['data' => ['tier' => ['perks'], 'balance', 'ledger']]);

    $this->customer->forceFill(['tier' => 'platinum'])->save();
    $this->actingAsApp($this->kit->customer, 'customer')->withHeader('Accept-Language', 'ar')->getJson('/api/v1/me/loyalty')
        ->assertOk()->assertJsonPath('data.tier.next', null)->assertJsonPath('data.tier.multiplier', 2);
});
