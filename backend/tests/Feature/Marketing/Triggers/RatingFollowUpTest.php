<?php

use App\Domain\Identity\Models\Device;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Orders\Enums\CouponType;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Marketing\Triggers\Fakes\TriggerFakes;
use Tests\Feature\Notifications\Fakes\RecordingPush;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-20 12:00:00');
    $this->kit = OrderKit::build();
    $this->fakes = TriggerFakes::install($this->app);
    $this->push = RecordingPush::install($this->app);
    $this->order = $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()->subHour()]);
    $this->rate = fn (array $body) => $this->actingAsApp($this->kit->customer, 'customer')
        ->postJson('/api/v1/orders/'.$this->order->code.'/rating', $body);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('sends a happy customer to the branch’s review page', function () {
    $this->kit->north->forceFill(['google_review_url' => 'https://g.page/r/burger-north/review'])->save();

    ($this->rate)(['food_stars' => 5])
        ->assertCreated()
        ->assertJsonPath('data.review_url', 'https://g.page/r/burger-north/review')
        ->assertJsonPath('data.apology_coupon', null);
});

it('says sorry for a low rating with a voucher and alerts the branch manager', function () {
    $manager = $this->kit->manager($this->kit->north);
    Device::query()->create(['user_id' => $manager->id, 'fcm_token' => 'mgr', 'platform' => 'android', 'app' => 'restaurant', 'locale' => 'en']);

    $response = ($this->rate)(['food_stars' => 2, 'comment' => 'Cold fries'])
        ->assertCreated()
        ->assertJsonPath('data.review_url', null)
        ->assertJsonPath('data.apology_coupon.type', 'percent')
        ->assertJsonPath('data.apology_coupon.value', 20);

    $coupon = Coupon::query()->where('code', $response->json('data.apology_coupon.code'))->sole();
    expect($coupon->customer_id)->toBe($this->order->customer_id)
        ->and($coupon->brand_id)->toBe($this->kit->brand->id)
        ->and($coupon->expires_at?->toDateString())->toBe('2027-01-03');

    $alerts = $this->push->ofType('manager.alert');
    expect($alerts)->toHaveCount(1)
        ->and($alerts[0]['message']->data['kind'])->toBe('low_rating')
        ->and($alerts[0]['message']->data['stars'])->toBe('2')
        ->and($alerts[0]['message']->notification?->body)->toContain('Cold fries');
});

it('uses the campaign’s threshold and reward, and no voucher when the campaign is off', function () {
    $this->fakes->campaign(CampaignTrigger::RatingRequest, $this->kit->company->id, params: ['low_stars' => 2], reward: new CouponSpec(CouponType::FreeDelivery->value, validDays: 30));
    ($this->rate)(['food_stars' => 3])->assertCreated()->assertJsonPath('data.apology_coupon', null);

    $other = $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()]);
    $this->actingAsApp($this->kit->customer, 'customer')->postJson('/api/v1/orders/'.$other->code.'/rating', ['food_stars' => 1])
        ->assertCreated()->assertJsonPath('data.apology_coupon.type', 'free_delivery')->assertJsonPath('data.apology_coupon.value', 0);

    $this->fakes->campaign(CampaignTrigger::RatingRequest, $this->kit->company->id, params: ['low_stars' => 2], enabled: false);
    $third = $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()]);
    $this->actingAsApp($this->kit->customer, 'customer')->postJson('/api/v1/orders/'.$third->code.'/rating', ['food_stars' => 1])
        ->assertCreated()->assertJsonPath('data.apology_coupon', null);
});
