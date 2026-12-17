<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Address;
use App\Domain\Customers\Models\Customer;
use App\Domain\Loyalty\Enums\LedgerType;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Marketing\Triggers\AbandonedCartTrigger;
use App\Domain\Marketing\Triggers\BirthdayTrigger;
use App\Domain\Marketing\Triggers\CrossBrandTrigger;
use App\Domain\Marketing\Triggers\IdleCapacityTrigger;
use App\Domain\Marketing\Triggers\MomentTrigger;
use App\Domain\Marketing\Triggers\PointsExpiringTrigger;
use App\Domain\Marketing\Triggers\RatingRequestTrigger;
use App\Domain\Marketing\Triggers\Weather\WeatherNow;
use App\Domain\Marketing\Triggers\WelcomeTrigger;
use App\Domain\Marketing\Triggers\WinBackTrigger;
use App\Domain\Orders\Enums\CouponType;
use App\Domain\Shared\Settings\SettingLevel;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Marketing\Triggers\Fakes\TriggerFakes;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

// 12:00 in Riyadh (UTC+3), a Sunday.
beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-20 09:00:00');
    $this->kit = OrderKit::build();
    $this->fakes = TriggerFakes::install($this->app);
    $this->kit->customer->forceFill(['locale' => 'en'])->save();
    $this->customer = Customer::for($this->kit->customer);
    $this->company = $this->kit->company->id;
    $this->run = fn (string $trigger) => app($trigger)->run();
    $this->later = function (int $minutes) {
        CarbonImmutable::setTestNow(CarbonImmutable::now()->addMinutes($minutes));
    };
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('welcomes a customer after their first delivery, once', function () {
    $this->fakes->campaign(CampaignTrigger::Welcome, $this->company, params: ['delay_minutes' => 60], reward: new CouponSpec('percent', 10, validDays: 14));
    $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()]);

    expect(($this->run)(WelcomeTrigger::class))->toBe(0);

    ($this->later)(61);
    expect(($this->run)(WelcomeTrigger::class))->toBe(1);
    $message = $this->fakes->of(CampaignTrigger::Welcome)[0];
    $coupon = Coupon::query()->findOrFail($message->couponId);
    expect($message->dedupeKey)->toBe('welcome')
        ->and($message->link)->toBe('/wallet')
        ->and($message->vars)->toHaveKeys(['name', 'brand', 'referral_code', 'code', 'offer'])
        ->and($message->vars['offer'])->toBe('10% off')
        ->and($coupon->customer_id)->toBe($this->customer->id)
        ->and($coupon->type)->toBe(CouponType::Percent)
        ->and($coupon->max_uses_per_customer)->toBe(1)
        ->and($message->campaign->copy['en']['body'])->toBe(__('campaigns.welcome.reward.body', [], 'en'));

    ($this->later)(30);
    $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()]);
    ($this->later)(120);
    expect(($this->run)(WelcomeTrigger::class))->toBe(0)->and($this->fakes->sent)->toHaveCount(1);
});

it('does not welcome a customer who already had a delivery before', function () {
    $this->fakes->campaign(CampaignTrigger::Welcome, $this->company, params: ['delay_minutes' => 0]);
    $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()->subMonths(3), 'created_at' => CarbonImmutable::now()->subMonths(3)]);
    $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()->subHour()]);

    expect(($this->run)(WelcomeTrigger::class))->toBe(0);
});

it('sends nothing for a switched-off campaign and deletes the voucher when the sender holds a message back', function () {
    $this->fakes->campaign(CampaignTrigger::Welcome, $this->company, params: ['delay_minutes' => 0], enabled: false);
    $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()->subHour()]);
    expect(($this->run)(WelcomeTrigger::class))->toBe(0)->and($this->fakes->sent)->toBe([]);

    $this->fakes->campaign(CampaignTrigger::Welcome, $this->company, params: ['delay_minutes' => 0], reward: new CouponSpec('percent', 10));
    $this->fakes->answer = SendOutcome::Capped;
    expect(($this->run)(WelcomeTrigger::class))->toBe(0)
        ->and($this->fakes->sent)->toHaveCount(1)
        ->and(Coupon::query()->count())->toBe(0);

    // Settled: the next run does not try again.
    ($this->run)(WelcomeTrigger::class);
    expect($this->fakes->sent)->toHaveCount(1);
});

it('reminds of an abandoned cart after the wait, once per cart, and not after an order', function () {
    $this->fakes->campaign(CampaignTrigger::AbandonedCart, $this->company, params: ['after_minutes' => 30]);
    $this->actingAsApp($this->kit->customer, 'customer')
        ->putJson('/api/v1/me/cart', ['brand_slug' => 'burger-house', 'branch_id' => $this->kit->north->id, 'items' => $this->kit->cart(), 'subtotal' => OrderKit::CART_SUBTOTAL, 'currency' => 'SAR'])
        ->assertNoContent();

    ($this->later)(29);
    expect(($this->run)(AbandonedCartTrigger::class))->toBe(0);
    ($this->later)(2);
    expect(($this->run)(AbandonedCartTrigger::class))->toBe(1);
    $message = $this->fakes->sent[0];
    expect($message->vars['items'])->toBe(3)
        ->and($message->link)->toBe('/b/burger-house?cart=1')
        ->and($message->branchId)->toBe($this->kit->north->id);
    expect(($this->run)(AbandonedCartTrigger::class))->toBe(0);

    // A changed cart that is then ordered gets no reminder.
    $this->actingAsApp($this->kit->customer, 'customer')
        ->putJson('/api/v1/me/cart', ['brand_slug' => 'burger-house', 'branch_id' => null, 'items' => $this->kit->cart(), 'subtotal' => 100, 'currency' => 'SAR'])
        ->assertNoContent();
    ($this->later)(1);
    $this->kit->order($this->kit->north, ['status' => 'pending_acceptance', 'created_at' => CarbonImmutable::now()]);
    ($this->later)(60);
    expect(($this->run)(AbandonedCartTrigger::class))->toBe(0);
});

it('asks for a rating after delivery, once, and not for a rated order', function () {
    $this->fakes->campaign(CampaignTrigger::RatingRequest, $this->company, params: ['after_minutes' => 20]);
    $order = $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()]);
    $rated = $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()]);
    $this->actingAsApp($this->kit->customer, 'customer')
        ->postJson('/api/v1/orders/'.$rated->code.'/rating', ['food_stars' => 4])->assertCreated();

    ($this->later)(10);
    expect(($this->run)(RatingRequestTrigger::class))->toBe(0);
    ($this->later)(11);
    expect(($this->run)(RatingRequestTrigger::class))->toBe(1);
    $message = $this->fakes->sent[0];
    expect($message->dedupeKey)->toBe('order:'.$order->id)
        ->and($message->pushType)->toBe('rating.request')
        ->and($message->link)->toBe('/orders/'.$order->code.'?rate=1');
    expect(($this->run)(RatingRequestTrigger::class))->toBe(0);
});

it('wins back a lapsed customer step by step with growing vouchers', function () {
    $this->fakes->campaign(CampaignTrigger::WinBack, $this->company, params: ['steps' => [
        ['days' => 14, 'percent' => 0], ['days' => 30, 'percent' => 10], ['days' => 60, 'percent' => 20],
    ]]);
    $last = CarbonImmutable::now()->subDays(13);
    $this->kit->order($this->kit->north, ['created_at' => $last, 'delivered_at' => $last]);
    $this->customer->forceFill(['last_order_at' => $last])->save();

    expect(($this->run)(WinBackTrigger::class))->toBe(0);

    CarbonImmutable::setTestNow(CarbonImmutable::now()->addDays(1));
    expect(($this->run)(WinBackTrigger::class))->toBe(1)
        ->and($this->fakes->sent[0]->couponId)->toBeNull()
        ->and($this->fakes->sent[0]->campaign->copy['en']['body'])->toBe(__('campaigns.win_back.plain.body', [], 'en'));
    expect(($this->run)(WinBackTrigger::class))->toBe(0);

    CarbonImmutable::setTestNow(CarbonImmutable::now()->addDays(16));
    expect(($this->run)(WinBackTrigger::class))->toBe(1);
    $coupon = Coupon::query()->findOrFail($this->fakes->sent[1]->couponId);
    expect($coupon->value)->toBe(10)->and($this->fakes->sent[1]->vars['step'])->toBe(2);

    CarbonImmutable::setTestNow(CarbonImmutable::now()->addDays(30));
    expect(($this->run)(WinBackTrigger::class))->toBe(1)
        ->and(Coupon::query()->findOrFail($this->fakes->sent[2]->couponId)->value)->toBe(20);

    // Long gone: the last step closes after 30 days.
    CarbonImmutable::setTestNow(CarbonImmutable::now()->addDays(40));
    $this->fakes->sent = [];
    expect(($this->run)(WinBackTrigger::class))->toBe(0);
});

it('wishes a happy birthday at the local send time, with bonus points times the tier', function () {
    $this->fakes->campaign(CampaignTrigger::Birthday, $this->company, params: ['send_at' => '13:00', 'bonus_points' => 100]);
    $this->customer->forceFill(['birthday' => '1990-12-20', 'tier' => 'gold'])->save();
    $this->kit->order($this->kit->north);

    expect(($this->run)(BirthdayTrigger::class))->toBe(0); // 12:00 in Riyadh

    ($this->later)(61);
    expect(($this->run)(BirthdayTrigger::class))->toBe(1)
        ->and($this->fakes->sent[0]->vars['points'])->toBe(150)
        ->and($this->customer->refresh()->points)->toBe(150)
        ->and(LoyaltyEntry::query()->where('type', LedgerType::BirthdayBonus)->count())->toBe(1);

    ($this->later)(60);
    expect(($this->run)(BirthdayTrigger::class))->toBe(0)->and($this->customer->refresh()->points)->toBe(150);
});

it('treats 29 February as the 28th in other years', function () {
    expect(BirthdayTrigger::isBirthday(CarbonImmutable::parse('2000-02-29'), CarbonImmutable::parse('2027-02-28 12:00')))->toBeTrue()
        ->and(BirthdayTrigger::isBirthday(CarbonImmutable::parse('2000-02-29'), CarbonImmutable::parse('2028-02-28 12:00')))->toBeFalse()
        ->and(BirthdayTrigger::isBirthday(CarbonImmutable::parse('2000-02-29'), CarbonImmutable::parse('2028-02-29 12:00')))->toBeTrue();
});

it('introduces a loyal customer to a sister brand that delivers to them', function () {
    $this->fakes->campaign(CampaignTrigger::CrossBrand, $this->company, params: ['after_orders' => 2]);
    $pizza = Brand::factory()->for($this->kit->company)->create(['slug' => 'pizza-place', 'name_en' => 'Pizza Place']);
    Branch::factory()->for($pizza)->at(24.7000, 46.7000, 6)->create();
    $far = Brand::factory()->for($this->kit->company)->create(['slug' => 'far-away']);
    Branch::factory()->for($far)->at(25.5000, 46.7000, 3)->create();
    $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()->subDays(3), 'delivery_lat' => OrderKit::HOME['lat'], 'delivery_lng' => OrderKit::HOME['lng']]);

    expect(($this->run)(CrossBrandTrigger::class))->toBe(0);

    $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()->subDay(), 'delivery_lat' => OrderKit::HOME['lat'], 'delivery_lng' => OrderKit::HOME['lng']]);
    expect(($this->run)(CrossBrandTrigger::class))->toBe(1);
    $message = $this->fakes->sent[0];
    expect($message->brandId)->toBe($pizza->id)
        ->and($message->link)->toBe('/b/pizza-place')
        ->and($message->dedupeKey)->toBe('cross:'.$pizza->id);
    expect(($this->run)(CrossBrandTrigger::class))->toBe(0);
});

it('reminds of points about to expire within the notice, once', function () {
    $this->fakes->campaign(CampaignTrigger::PointsExpiring, $this->company, params: ['days_before' => 3]);
    app(SettingsService::class)->set('loyalty.points_expire_months', 12, SettingLevel::Company, $this->company);
    $this->kit->order($this->kit->north);
    LoyaltyEntry::query()->create(['customer_id' => $this->customer->id, 'company_id' => $this->company, 'type' => LedgerType::Earn, 'points' => 300, 'balance_after' => 300, 'created_at' => CarbonImmutable::parse('2025-12-25 10:00')]);
    $this->customer->forceFill(['points' => 300])->save();

    expect(($this->run)(PointsExpiringTrigger::class))->toBe(0); // 5 days away

    CarbonImmutable::setTestNow('2026-12-23 09:00:00');
    expect(($this->run)(PointsExpiringTrigger::class))->toBe(1)
        ->and($this->fakes->sent[0]->vars['points'])->toBe(300)
        ->and($this->fakes->sent[0]->vars['date'])->toBe('25/12');
    expect(($this->run)(PointsExpiringTrigger::class))->toBe(0);
});

it('sends a quiet-kitchen flash offer to customers inside the zone after the branch has been quiet long enough', function () {
    $this->fakes->campaign(CampaignTrigger::IdleCapacity, $this->company, $this->kit->brand->id, params: ['load_below_percent' => 30, 'for_minutes' => 20, 'offer_minutes' => 60]);
    $this->kit->south->forceFill(['is_active' => false])->save();
    Address::query()->create(['customer_id' => $this->customer->id, 'label' => 'Home', 'lat' => OrderKit::HOME['lat'], 'lng' => OrderKit::HOME['lng']]);
    $outside = Customer::for($this->kit->otherCustomer);
    Address::query()->create(['customer_id' => $outside->id, 'label' => 'Home', ...OrderKit::FAR]);

    expect(($this->run)(IdleCapacityTrigger::class))->toBe(0); // starts the quiet spell
    ($this->later)(10);
    expect(($this->run)(IdleCapacityTrigger::class))->toBe(0);
    ($this->later)(11);
    expect(($this->run)(IdleCapacityTrigger::class))->toBe(1);

    $message = $this->fakes->sent[0];
    $coupon = Coupon::query()->findOrFail($message->couponId);
    expect($message->customer->id)->toBe($this->customer->id)
        ->and($message->branchId)->toBe($this->kit->north->id)
        ->and($message->vars['minutes'])->toBe(60)
        ->and($coupon->branch_id)->toBe($this->kit->north->id)
        ->and($coupon->value)->toBe(15)
        ->and($coupon->expires_at?->equalTo(CarbonImmutable::now()->addMinutes(60)))->toBeTrue();

    // No new offer while this one runs.
    ($this->later)(30);
    expect(($this->run)(IdleCapacityTrigger::class))->toBe(0);
});

it('limits flash offers per branch per day', function () {
    $this->kit->setting('marketing.idle_capacity_max_per_day', 0);
    $this->fakes->campaign(CampaignTrigger::IdleCapacity, $this->company, $this->kit->brand->id, params: ['for_minutes' => 5]);
    Address::query()->create(['customer_id' => $this->customer->id, 'label' => 'Home', 'lat' => OrderKit::HOME['lat'], 'lng' => OrderKit::HOME['lng']]);

    ($this->run)(IdleCapacityTrigger::class);
    ($this->later)(10);
    expect(($this->run)(IdleCapacityTrigger::class))->toBe(0);
});

it('picks customers whose saved address is inside the zone polygon, not just its box', function () {
    Address::query()->create(['customer_id' => $this->customer->id, 'label' => 'Home', 'lat' => OrderKit::HOME['lat'], 'lng' => OrderKit::HOME['lng']]);
    // Box corner of north's 6 km zone: inside the bounding box, outside the circle.
    Address::query()->create(['customer_id' => Customer::for($this->kit->otherCustomer)->id, 'label' => 'Corner', 'lat' => $this->kit->north->zone_max_lat - 0.001, 'lng' => $this->kit->north->zone_max_lng - 0.001]);

    expect(app(IdleCapacityTrigger::class)->customersInZone($this->kit->north, 10))->toBe([$this->customer->id]);
});

it('sends a moment when its local window matches, and a rainy one only in the rain', function () {
    $this->fakes->campaign(CampaignTrigger::Moment, $this->company, $this->kit->brand->id, params: ['rules' => [
        ['kind' => 'rainy', 'days' => [1, 2, 3, 4, 5, 6, 7], 'from' => '00:00', 'to' => '24:00', 'min_mm' => 0.5],
        ['kind' => 'lunch', 'days' => [7], 'from' => '12:30', 'to' => '14:00'],
    ]]);
    $this->kit->south->forceFill(['is_active' => false])->save();
    $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()->subDays(10), 'created_at' => CarbonImmutable::now()->subDays(10)]);

    expect(($this->run)(MomentTrigger::class))->toBe(0); // 12:00, dry

    $this->fakes->weather = new WeatherNow(2.4, 63);
    expect(($this->run)(MomentTrigger::class))->toBe(1)
        ->and($this->fakes->sent[0]->vars['kind'])->toBe('rainy')
        ->and($this->fakes->sent[0]->dedupeKey)->toBe('moment:rainy:'.$this->kit->brand->id.':2026-12-20')
        ->and($this->fakes->sent[0]->campaign->copy['en']['body'])->toBe(__('campaigns.moment.kinds.rainy.body', [], 'en'));

    $this->fakes->weather = null;
    ($this->later)(40); // 12:40 Sunday
    expect(($this->run)(MomentTrigger::class))->toBe(1)->and($this->fakes->sent[1]->vars['kind'])->toBe('lunch');
    expect(($this->run)(MomentTrigger::class))->toBe(0);
});

it('runs triggers from the console', function () {
    $this->artisan('marketing:triggers', ['trigger' => ['welcome', 'moment']])
        ->expectsOutputToContain('welcome')
        ->assertSuccessful();
    $this->artisan('marketing:triggers', ['trigger' => ['nope']])->assertFailed();
});
