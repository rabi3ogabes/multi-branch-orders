<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\Role;
use App\Domain\Loyalty\Badges\Badge;
use App\Domain\Loyalty\Badges\BadgeRule;
use App\Domain\Loyalty\Badges\Badges;
use App\Domain\Loyalty\Badges\CustomerBadge;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Filament\Resources\LoyaltyBadges\LoyaltyBadgeResource;
use App\Filament\Resources\LoyaltyBadges\Pages\ManageLoyaltyBadges;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->customer = Customer::for($this->kit->customer);
    $this->badge = fn (array $overrides = []) => Badge::query()->create([
        'company_id' => $this->kit->company->id,
        'name_en' => 'First bite', 'name_ar' => 'أول لقمة', 'icon' => 'restaurant',
        'rule' => BadgeRule::Orders, 'threshold' => 1, 'bonus_points' => 50,
        ...$overrides,
    ]);
    $this->deliver = function (array $overrides = []): Order {
        $order = $this->kit->order($this->kit->north, ['type' => 'pickup', 'status' => 'ready', 'subtotal' => 5000, 'total' => 5000, 'delivered_at' => null, ...$overrides]);
        app(OrderStateMachine::class)->transition($order, OrderStatus::Delivered, Actor::system());

        return $order->refresh();
    };
    $this->api = fn () => $this->actingAsApp($this->kit->customer, 'customer');
});

it('awards a badge once, with its bonus points, when a delivery completes it', function () {
    $first = ($this->badge)();
    $three = ($this->badge)(['name_en' => 'Three in', 'threshold' => 3, 'bonus_points' => 0]);

    $order = ($this->deliver)();
    app(Badges::class)->award($order); // the same event twice

    expect(CustomerBadge::query()->where('badge_id', $first->id)->count())->toBe(1)
        ->and(CustomerBadge::query()->where('badge_id', $three->id)->count())->toBe(0)
        ->and(LoyaltyEntry::query()->where('type', LedgerType::BadgeBonus)->sole()->points)->toBe(50);

    ($this->api)()->getJson('/api/v1/me/badges')->assertOk()
        ->assertJsonPath('data.earned', 1)
        ->assertJsonPath('data.badges.0.name', 'First bite')
        ->assertJsonPath('data.badges.0.earned', true)
        ->assertJsonPath('data.badges.0.icon', 'restaurant')
        ->assertJsonPath('data.badges.1.earned', false)
        ->assertJsonPath('data.badges.1.progress', 1)
        ->assertJsonPath('data.badges.1.threshold', 3);

    ($this->api)()->getJson('/api/v1/me/loyalty')
        ->assertJsonPath('data.ledger.0.type', 'badge_bonus')
        ->assertJsonPath('data.ledger.0.label', 'Badge: First bite');
});

it('gives a badge already reached when the customer opens their badges', function () {
    $order = ($this->deliver)();
    $late = ($this->badge)(['name_en' => 'Added later']); // created after the delivery

    ($this->api)()->getJson('/api/v1/me/badges')->assertOk()
        ->assertJsonPath('data.earned', 1)
        ->assertJsonPath('data.awarded_now', 1)
        ->assertJsonPath('data.badges.0.earned', true);
    ($this->api)()->getJson('/api/v1/me/badges')->assertJsonPath('data.earned', 1)->assertJsonPath('data.awarded_now', 0);

    expect(CustomerBadge::query()->where('badge_id', $late->id)->sole()->order_id)->toBe($order->id)
        ->and(LoyaltyEntry::query()->where('type', LedgerType::BadgeBonus)->sum('points'))->toBe(50);
});

it('counts brands tried, spend, a brand, late nights and referrals', function () {
    $other = Brand::factory()->for($this->kit->company)->create();
    $brands = ($this->badge)(['name_en' => 'Explorer', 'rule' => BadgeRule::BrandsTried, 'threshold' => 2]);
    $spend = ($this->badge)(['name_en' => 'Big appetite', 'rule' => BadgeRule::Spend, 'threshold' => 9000]);
    $brandOnly = ($this->badge)(['name_en' => 'Other fan', 'rule' => BadgeRule::Orders, 'threshold' => 2, 'brand_id' => $other->id]);
    $late = ($this->badge)(['name_en' => 'Night owl', 'rule' => BadgeRule::LateNight, 'threshold' => 1]);
    $friends = ($this->badge)(['name_en' => 'Connector', 'rule' => BadgeRule::Referrals, 'threshold' => 1]);

    // 23:30 in Doha is 20:30 UTC: late. 14:00 in Doha is 11:00 UTC: not.
    ($this->deliver)(['created_at' => CarbonImmutable::parse('2026-12-01 20:30:00', 'UTC')]);
    ($this->deliver)(['brand_id' => $other->id, 'created_at' => CarbonImmutable::parse('2026-12-02 11:00:00', 'UTC')]);

    $friend = Customer::for($this->kit->otherCustomer);
    $friend->forceFill(['referred_by' => $this->customer->id])->save();
    $this->kit->order($this->kit->north, ['customer_id' => $friend->id, 'status' => 'delivered']);

    $progress = app(Badges::class)->progress($this->customer->id, $this->kit->company->id, collect([$brands, $spend, $brandOnly, $late, $friends]));
    expect($progress)->toBe([
        $brands->id => 2,
        $spend->id => 10000,
        $brandOnly->id => 1,
        $late->id => 1,
        $friends->id => 1,
    ]);
    expect(CustomerBadge::query()->where('customer_id', $this->customer->id)->pluck('badge_id')->sort()->values()->all())
        ->toBe(collect([$brands->id, $spend->id, $late->id])->sort()->values()->all());
});

it('lets HQ create a money badge and keeps it from other staff', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh());

    Livewire::test(ManageLoyaltyBadges::class)
        ->callAction('create', [
            'name_en' => 'Big appetite', 'name_ar' => 'شهية كبيرة', 'icon' => 'workspace_premium',
            'rule' => BadgeRule::Spend->value, 'threshold_money' => 500, 'bonus_points' => 300,
            'sort' => 0, 'is_active' => true,
        ])
        ->assertHasNoActionErrors();

    expect(Badge::query()->sole())
        ->company_id->toBe($this->kit->company->id)
        ->rule->toBe(BadgeRule::Spend)
        ->threshold->toBe(50000)
        ->bonus_points->toBe(300);

    $this->actingAs(User::factory()->staff(Role::BranchManager, $this->kit->company->id)->create()->refresh());
    expect(LoyaltyBadgeResource::canViewAny())->toBeFalse();
});
