<?php

use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Broadcasts\BroadcastRunner;
use App\Domain\Marketing\Broadcasts\BroadcastStatus;
use App\Domain\Marketing\Broadcasts\RewardIssuer;
use App\Domain\Marketing\Broadcasts\VariantPicker;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Marketing\Models\Broadcast;
use App\Domain\Marketing\Models\CampaignMessage;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Marketing\Segments\SegmentBuilder;
use App\Domain\Orders\Enums\CouponType;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Marketing\Engine\EngineKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC'));
    $this->engine = EngineKit::build($this->app);
    $kit = $this->engine->kit;

    // Six customers with a delivered order each: the kit's own and five more.
    $this->customers = collect([$this->engine->customer]);
    foreach (range(1, 5) as $i) {
        $this->customers->push($this->engine->anotherCustomer('Customer '.$i));
    }
    foreach ($this->customers as $customer) {
        $kit->order($kit->north, ['customer_id' => $customer->id, 'created_at' => CarbonImmutable::now()->subDays(3)]);
    }
    app(SegmentBuilder::class)->run();

    // Personal coupons without the coupon engine: a plain row per customer.
    $this->issued = [];
    $this->app->instance(RewardIssuer::class, new class($kit->company->id, $this->issued) implements RewardIssuer
    {
        /** @param  list<array{customer: int, reason: string, brand: int|null}>  $log */
        public function __construct(private int $companyId, private array &$log) {}

        public function issue(Customer $customer, CouponSpec $spec, string $reason, ?int $brandId): Coupon
        {
            $this->log[] = ['customer' => $customer->id, 'reason' => $reason, 'brand' => $brandId];

            return Coupon::query()->create([
                'company_id' => $this->companyId, 'brand_id' => $brandId, 'customer_id' => $customer->id,
                'code' => Coupon::newCode('BC'), 'type' => CouponType::from($spec->type), 'value' => $spec->value,
                'max_uses' => 1, 'max_uses_per_customer' => 1, 'reason' => $reason,
            ]);
        }
    });

    $this->broadcast = fn (array $attributes = []) => Broadcast::query()->create([
        'company_id' => $kit->company->id,
        'name' => 'Weekend treat',
        'segment' => [],
        'variants' => [
            ['key' => 'A', 'weight' => 1, 'copy' => ['en' => ['title' => 'A for {name}', 'body' => 'Plain.'], 'ar' => ['title' => 'أ', 'body' => 'أ']]],
            ['key' => 'B', 'weight' => 1, 'copy' => ['en' => ['title' => 'B for {name}', 'body' => 'Code {code}'], 'ar' => ['title' => 'ب', 'body' => '{code}']],
                'reward' => ['type' => 'percent', 'value' => 15, 'valid_days' => 3]],
        ],
        'channel' => 'auto',
        'link' => '/b/burger-house',
        'status' => BroadcastStatus::Scheduled,
        'scheduled_at' => CarbonImmutable::now()->addHour(),
        ...$attributes,
    ]);
});

it('waits for its time, then sends to the whole segment once', function () {
    $broadcast = ($this->broadcast)();
    $runner = app(BroadcastRunner::class);

    expect($runner->tick()['started'])->toBe(0)
        ->and($broadcast->refresh()->status)->toBe(BroadcastStatus::Scheduled);

    $this->travel(61)->minutes();
    $tally = $runner->tick();

    expect($tally)->toBe(['started' => 1, 'sent' => 6, 'skipped' => 0, 'finished' => 1]);
    $broadcast->refresh();
    expect($broadcast->status)->toBe(BroadcastStatus::Sent)
        ->and($broadcast->audience_count)->toBe(6)
        ->and($broadcast->sent_count)->toBe(6)
        ->and($broadcast->finished_at)->not->toBeNull();

    $messages = CampaignMessage::query()->where('broadcast_id', $broadcast->id)->get();
    expect($messages)->toHaveCount(6)
        ->and($messages->pluck('campaign_id')->unique()->all())->toBe([null])
        ->and($messages->pluck('trigger')->unique()->all())->toEqual([CampaignTrigger::Broadcast])
        ->and($messages->every(fn (CampaignMessage $m) => $m->outcome === SendOutcome::Sent))->toBeTrue();

    expect($runner->tick())->toBe(['started' => 0, 'sent' => 0, 'skipped' => 0, 'finished' => 0])
        ->and(CampaignMessage::query()->count())->toBe(6);
});

it('splits variants deterministically and mints coupons only for rewarded variants', function () {
    $broadcast = ($this->broadcast)(['scheduled_at' => CarbonImmutable::now()]);
    app(BroadcastRunner::class)->tick();

    $messages = CampaignMessage::query()->where('broadcast_id', $broadcast->id)->get()->keyBy('customer_id');
    foreach ($this->customers as $customer) {
        $expected = VariantPicker::pick($broadcast->variants, $broadcast->id, $customer->id)['key'];
        $message = $messages[$customer->id];
        expect($message->variant)->toBe($expected);

        if ($expected === 'B') {
            expect($message->coupon_id)->not->toBeNull()
                ->and(Coupon::query()->find($message->coupon_id)->customer_id)->toBe($customer->id);
        } else {
            expect($message->coupon_id)->toBeNull();
        }
    }

    $bCount = $messages->where('variant', 'B')->count();
    expect(count($this->issued))->toBe($bCount)
        ->and(collect($this->issued)->pluck('reason')->unique()->all())->toBe($bCount > 0 ? ['broadcast'] : []);

    $pushes = collect($this->engine->push->ofType('marketing'));
    $codes = Coupon::query()->pluck('code')->all();
    foreach ($pushes as $push) {
        $title = $push['message']->notification?->title;
        if (str_starts_with((string) $title, 'B for')) {
            expect($codes)->toContain(substr((string) $push['message']->notification?->body, 5));
        }
    }
});

it('picks the same variant every time and honours weights', function () {
    $variants = [['key' => 'A', 'weight' => 3], ['key' => 'B', 'weight' => 1], ['key' => 'Z', 'weight' => 0]];

    $counts = ['A' => 0, 'B' => 0, 'Z' => 0];
    foreach (range(1, 2000) as $customerId) {
        $first = VariantPicker::pick($variants, 42, $customerId)['key'];
        expect(VariantPicker::pick($variants, 42, $customerId)['key'])->toBe($first);
        $counts[$first]++;
    }

    expect($counts['Z'])->toBe(0)
        ->and($counts['A'])->toBeGreaterThan(1350)->toBeLessThan(1650)
        ->and(VariantPicker::pick([], 1, 1))->toBeNull();
});

it('works through a large audience in chunks within the per-tick budget', function () {
    config(['marketing.broadcasts.chunk' => 2, 'marketing.broadcasts.per_tick' => 4]);
    $broadcast = ($this->broadcast)(['scheduled_at' => CarbonImmutable::now()]);
    $runner = app(BroadcastRunner::class);

    expect($runner->tick())->toBe(['started' => 1, 'sent' => 4, 'skipped' => 0, 'finished' => 0])
        ->and($broadcast->refresh()->status)->toBe(BroadcastStatus::Sending)
        ->and($broadcast->cursor)->toBeGreaterThan(0);

    expect($runner->tick())->toMatchArray(['sent' => 2, 'finished' => 1])
        ->and($broadcast->refresh()->status)->toBe(BroadcastStatus::Sent)
        ->and(CampaignMessage::query()->count())->toBe(6);
});

it('skips customers the policy holds back and counts them', function () {
    $this->customers[1]->forceFill(['push_marketing' => false, 'wa_opt_in' => false])->save();
    $broadcast = ($this->broadcast)(['scheduled_at' => CarbonImmutable::now()]);

    expect(app(BroadcastRunner::class)->tick())->toMatchArray(['sent' => 5, 'skipped' => 1])
        ->and($broadcast->refresh()->skipped_count)->toBe(1)
        ->and(collect($this->issued)->pluck('customer')->all())->not->toContain($this->customers[1]->id);
});

it('targets its brand and segment', function () {
    $other = Brand::factory()->for($this->engine->kit->company)->create();
    $broadcast = ($this->broadcast)(['brand_id' => $other->id]);

    expect(app(BroadcastRunner::class)->audience($broadcast)->count())->toBe(0);

    $broadcast = ($this->broadcast)(['segment' => ['segment' => ['new']]]);
    expect(app(BroadcastRunner::class)->audience($broadcast)->count())->toBe(6);
    $broadcast = ($this->broadcast)(['segment' => ['segment' => ['vip']]]);
    expect(app(BroadcastRunner::class)->audience($broadcast)->count())->toBe(0);
});

it('sends now, cancels, and stops a cancelled broadcast mid-way', function () {
    config(['marketing.broadcasts.chunk' => 2, 'marketing.broadcasts.per_tick' => 2]);
    $runner = app(BroadcastRunner::class);

    $draft = ($this->broadcast)(['status' => BroadcastStatus::Draft, 'scheduled_at' => null]);
    $runner->sendNow($draft);
    expect($draft->refresh()->status)->toBe(BroadcastStatus::Scheduled)
        ->and($draft->scheduled_at->equalTo(CarbonImmutable::now()))->toBeTrue();

    $runner->tick();
    expect($draft->refresh()->status)->toBe(BroadcastStatus::Sending);

    $runner->cancel($draft);
    expect($runner->tick()['sent'])->toBe(0)
        ->and($draft->refresh()->status)->toBe(BroadcastStatus::Cancelled)
        ->and(CampaignMessage::query()->count())->toBe(2);

    $sent = ($this->broadcast)(['status' => BroadcastStatus::Sent]);
    $runner->cancel($sent);
    $runner->sendNow($sent);
    expect($sent->refresh()->status)->toBe(BroadcastStatus::Sent);
});

it('runs from the scheduler command', function () {
    ($this->broadcast)(['scheduled_at' => CarbonImmutable::now()]);

    $this->artisan('marketing:broadcasts')->assertSuccessful();

    expect(CampaignMessage::query()->count())->toBe(6);
});
