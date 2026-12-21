<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\Role;
use App\Domain\Marketing\Campaigns\CampaignDefaults;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Marketing\Models\Campaign;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Marketing\Models\CouponRedemption;
use App\Domain\Marketing\Triggers\BirthdayTrigger;
use App\Domain\Orders\Enums\CouponType;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Marketing\Triggers\Fakes\TriggerFakes;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

// 12:00 in Riyadh and Doha (UTC+3).
beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-20 09:00:00');
    $this->kit = OrderKit::build();
    $this->customer = Customer::for($this->kit->customer);
});

afterEach(fn () => CarbonImmutable::setTestNow());

describe('profile', function () {
    it('saves a full name and a date of birth, and answers like GET /me', function () {
        $this->actingAsApp($this->kit->customer, 'customer')
            ->patchJson('/api/v1/me', ['name' => 'Sara Al-Kuwari', 'birthday' => '1994-03-08'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Sara Al-Kuwari')
            ->assertJsonPath('data.birthday', '1994-03-08')
            ->assertJsonPath('data.delivered_orders', 0);

        expect($this->customer->refresh()->birthday?->format('Y-m-d'))->toBe('1994-03-08');
    });

    it('counts delivered orders on /me, for the nudge after the first one', function () {
        $this->kit->order($this->kit->north, ['delivered_at' => CarbonImmutable::now()]);
        $this->kit->order($this->kit->north);

        $this->actingAsApp($this->kit->customer, 'customer')->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.delivered_orders', 1)
            ->assertJsonPath('data.birthday', null);
    });

    it('refuses a date of birth in the future, too old or under 13 years ago', function (string $birthday, string $message) {
        $this->actingAsApp($this->kit->customer, 'customer')
            ->withHeader('Accept-Language', 'en')
            ->patchJson('/api/v1/me', ['birthday' => $birthday])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['birthday' => $message]);

        expect($this->customer->refresh()->birthday)->toBeNull();
    })->with([
        'future' => ['2027-01-01', 'at least 13 years old'],
        'twelve years old' => ['2014-12-21', 'at least 13 years old'],
        'before 1900' => ['1899-12-31', 'birthday'],
        'not a date' => ['08/03/1994', 'birthday'],
    ]);

    it('takes a customer who turns 13 today', function () {
        $this->actingAsApp($this->kit->customer, 'customer')
            ->patchJson('/api/v1/me', ['birthday' => '2013-12-20'])
            ->assertOk()
            ->assertJsonPath('data.birthday', '2013-12-20');
    });

    it('keeps the date of birth once set: the customer can neither change nor clear it', function () {
        $this->customer->forceFill(['birthday' => '1994-03-08'])->save();
        $app = $this->actingAsApp($this->kit->customer, 'customer')->withHeader('Accept-Language', 'en');

        $app->patchJson('/api/v1/me', ['birthday' => '1994-12-20'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['birthday' => 'already set']);
        $app->patchJson('/api/v1/me', ['birthday' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['birthday']);
        expect($this->customer->refresh()->birthday?->format('Y-m-d'))->toBe('1994-03-08');

        // The same date again, or other fields alone, are fine.
        $app->patchJson('/api/v1/me', ['birthday' => '1994-03-08', 'name' => 'Sara'])->assertOk()->assertJsonPath('data.name', 'Sara');
        $app->patchJson('/api/v1/me', ['locale' => 'ar'])->assertOk()->assertJsonPath('data.birthday', '1994-03-08');
    });

    it('lets HQ correct a customer’s date of birth in Users', function () {
        Filament::setCurrentPanel('admin');
        $this->customer->forceFill(['birthday' => '1994-03-08'])->save();
        $this->actingAs(User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh());

        Livewire::test(EditUser::class, ['record' => $this->kit->customer->getRouteKey()])
            ->assertSchemaStateSet(['customer_birthday' => '1994-03-08'])
            ->fillForm(['customer_birthday' => '1994-03-18'])
            ->call('save')
            ->assertHasNoFormErrors();

        expect($this->customer->refresh()->birthday?->format('Y-m-d'))->toBe('1994-03-18');
    });
});

describe('the birthday treat', function () {
    beforeEach(function () {
        $this->fakes = TriggerFakes::install($this->app);
        $this->kit->customer->forceFill(['locale' => 'en'])->save();
        $this->kit->order($this->kit->north); // their branch's time zone (UTC+3)
        $this->treat = fn (array $params = ['send_at' => '10:00', 'bonus_points' => 0], bool $enabled = true) => $this->fakes->campaign(
            CampaignTrigger::Birthday,
            $this->kit->company->id,
            params: $params,
            reward: new CouponSpec('percent', 25, validDays: 5),
            enabled: $enabled,
        );
        $this->run = fn () => app(BirthdayTrigger::class)->run();
        $this->birthdayCoupons = fn () => Coupon::query()->where('customer_id', $this->customer->id)->where('reason', 'birthday');
    });

    it('issues exactly one personal coupon on the birthday', function () {
        ($this->treat)();
        $this->customer->forceFill(['birthday' => '1990-12-20'])->save();

        expect(($this->run)())->toBe(1);

        $coupon = ($this->birthdayCoupons)()->sole();
        $message = $this->fakes->of(CampaignTrigger::Birthday)[0];
        expect($coupon)
            ->type->toBe(CouponType::Percent)
            ->value->toBe(25)
            ->max_uses->toBe(1)
            ->max_uses_per_customer->toBe(1)
            ->code->toStartWith('BIRTHDAY-')
            ->and($coupon->expires_at?->toDateString())->toBe('2026-12-25')
            ->and($message->couponId)->toBe($coupon->id)
            ->and($message->dedupeKey)->toBe('birthday:2026')
            ->and($message->link)->toBe('/wallet')
            ->and($message->vars['code'])->toBe($coupon->code)
            ->and($message->vars['offer'])->toBe('25% off')
            // No points this time: the coupon-only birthday message.
            ->and($message->campaign->copy['en']['body'])->toBe(__('campaigns.birthday.treat.body', [], 'en'))
            ->and($message->campaign->copy['ar']['title'])->toBe(__('campaigns.birthday.treat.title', [], 'ar'));

        // The scheduler runs every 15 minutes: still one coupon that day.
        CarbonImmutable::setTestNow('2026-12-20 15:00:00');
        expect(($this->run)())->toBe(0)
            ->and(($this->birthdayCoupons)()->count())->toBe(1)
            ->and($this->fakes->sent)->toHaveCount(1);
    });

    it('issues nothing on other days', function () {
        ($this->treat)();
        $this->customer->forceFill(['birthday' => '1990-12-21'])->save();

        expect(($this->run)())->toBe(0);
        CarbonImmutable::setTestNow('2026-12-22 09:00:00');
        expect(($this->run)())->toBe(0)
            ->and(($this->birthdayCoupons)()->count())->toBe(0)
            ->and($this->fakes->sent)->toBeEmpty();
    });

    it('waits for the send time in the customer’s local time (Doha, UTC+3)', function () {
        ($this->treat)(['send_at' => '13:00', 'bonus_points' => 0]);
        $this->customer->forceFill(['birthday' => '1990-12-20'])->save();

        expect(($this->run)())->toBe(0); // 12:00 local
        CarbonImmutable::setTestNow('2026-12-20 10:00:00');
        expect(($this->run)())->toBe(1)->and(($this->birthdayCoupons)()->count())->toBe(1);
    });

    it('issues nothing when HQ switches the birthday campaign off', function () {
        ($this->treat)(enabled: false);
        $this->customer->forceFill(['birthday' => '1990-12-20'])->save();

        expect(($this->run)())->toBe(0)
            ->and(($this->birthdayCoupons)()->count())->toBe(0)
            ->and($this->fakes->sent)->toBeEmpty();
    });

    it('gives the treat once per year', function () {
        ($this->treat)();
        $this->customer->forceFill(['birthday' => '1990-12-20'])->save();

        expect(($this->run)())->toBe(1);
        CarbonImmutable::setTestNow('2026-12-20 20:00:00'); // 23:00 local, same day
        expect(($this->run)())->toBe(0);

        // Next year: a new treat.
        CarbonImmutable::setTestNow('2027-12-20 09:00:00');
        expect(($this->run)())->toBe(1)
            ->and(($this->birthdayCoupons)()->count())->toBe(2)
            ->and(collect($this->fakes->sent)->pluck('dedupeKey')->all())->toBe(['birthday:2026', 'birthday:2027']);
    });

    it('keeps no coupon when the customer cannot be reached, and does not retry that year', function () {
        ($this->treat)();
        $this->fakes->answer = SendOutcome::Unreachable;
        $this->customer->forceFill(['birthday' => '1990-12-20'])->save();

        expect(($this->run)())->toBe(0)->and(($this->birthdayCoupons)()->count())->toBe(0);

        $this->fakes->answer = SendOutcome::Sent;
        CarbonImmutable::setTestNow('2026-12-20 12:00:00');
        expect(($this->run)())->toBe(0)->and(($this->birthdayCoupons)()->count())->toBe(0);
    });

    it('picks the birthday copy for what the customer gets', function () {
        expect(BirthdayTrigger::variants(coupon: true, points: true))->toBe(['reward'])
            ->and(BirthdayTrigger::variants(coupon: true, points: false))->toBe(['treat', 'reward'])
            ->and(BirthdayTrigger::variants(coupon: false, points: true))->toBe([])
            ->and(BirthdayTrigger::variants(coupon: false, points: false))->toBe(['wishes']);
    });

    it('starts every company’s birthday campaign with a treat', function () {
        app(CampaignDefaults::class)->install($this->kit->company);

        $campaign = Campaign::query()->where('trigger', CampaignTrigger::Birthday->value)->sole();
        expect($campaign->reward)->toBe(['type' => 'percent', 'value' => 20, 'max_discount' => null, 'min_subtotal' => 0, 'valid_days' => 7])
            ->and($campaign->enabled)->toBeTrue();
    });
});

describe('the wallet', function () {
    it('lists the customer’s own vouchers that still work, the birthday treat first to end', function () {
        $company = $this->kit->company->id;
        $make = fn (array $attributes) => Coupon::query()->create([
            'company_id' => $company,
            'customer_id' => $this->customer->id,
            'code' => Coupon::newCode('GIFT'),
            'type' => CouponType::Percent,
            'value' => 20,
            'max_uses' => 1,
            'max_uses_per_customer' => 1,
            'reason' => 'birthday',
            'expires_at' => CarbonImmutable::now()->addDays(7),
            ...$attributes,
        ]);

        $birthday = $make(['code' => 'BIRTHDAY-AAAAAA', 'expires_at' => CarbonImmutable::now()->addDays(3)]);
        $make(['code' => 'SORRY-BBBBBB', 'reason' => 'apology', 'type' => CouponType::FreeDelivery, 'value' => 0]);
        $make(['code' => 'OLD-CCCCCC', 'expires_at' => CarbonImmutable::now()->subMinute()]);
        $make(['code' => 'USED-DDDDDD', 'uses' => 1]);
        $redeemed = $make(['code' => 'USED-EEEEEE', 'max_uses' => null]);
        CouponRedemption::query()->create(['coupon_id' => $redeemed->id, 'customer_id' => $this->customer->id, 'order_id' => $this->kit->order($this->kit->north)->id, 'amount' => 100]);
        $make(['code' => 'OFF-FFFFFF', 'is_active' => false]);
        $make(['code' => 'THEIRS-GGGGGG', 'customer_id' => Customer::for($this->kit->otherCustomer)->id]);

        $this->actingAsApp($this->kit->customer, 'customer')
            ->withHeader('Accept-Language', 'en')
            ->getJson('/api/v1/me/coupons')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.code', $birthday->code)
            ->assertJsonPath('data.0.reason', 'birthday')
            ->assertJsonPath('data.0.title', 'Your birthday treat')
            ->assertJsonPath('data.0.type', 'percent')
            ->assertJsonPath('data.0.value', 20)
            ->assertJsonPath('data.1.code', 'SORRY-BBBBBB')
            ->assertJsonPath('data.1.title', 'With our apologies')
            ->assertJsonPath('data.1.value', null);

        $this->actingAsApp($this->kit->customer, 'driver')->getJson('/api/v1/me/coupons')->assertForbidden();
    });
});
