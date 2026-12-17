<?php

use App\Domain\Analytics\Reports\CampaignRoi;
use App\Domain\Analytics\Reports\CustomerCohorts;
use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Models\Broadcast;
use App\Domain\Marketing\Models\Campaign;
use App\Domain\Marketing\Models\CampaignConversion;
use App\Domain\Marketing\Models\CampaignMessage;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-16 10:00:00');
    $this->kit = OrderKit::build();
    $this->pizza = Brand::factory()->for($this->kit->company)->create(['slug' => 'pizza']);
    $this->east = Branch::factory()->for($this->pizza)->at(24.7000, 46.7500, 6)->create(['slug' => 'east'])->refresh();
    $this->customer = fn () => Customer::for(User::factory()->customer()->create()->refresh())->id;
    $this->buy = fn (int $customer, Branch $branch, string $when, array $extra = []) => $this->kit->order($branch, [
        'customer_id' => $customer, 'brand_id' => $branch->brand_id, 'created_at' => CarbonImmutable::parse($when, 'UTC'), ...$extra,
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('builds monthly cohorts, retention, repeat within 30 days and cross-brand customers', function () {
    [$a, $b, $c, $d, $e] = [($this->customer)(), ($this->customer)(), ($this->customer)(), ($this->customer)(), ($this->customer)()];
    $north = $this->kit->north;

    ($this->buy)($a, $north, '2026-10-05 12:00');
    ($this->buy)($a, $north, '2026-10-20 12:00');           // within 30 days
    ($this->buy)($a, $this->east, '2026-12-02 12:00');      // second brand in December
    ($this->buy)($b, $north, '2026-10-10 12:00');
    ($this->buy)($b, $north, '2026-11-25 12:00');           // 46 days later
    ($this->buy)($c, $this->east, '2026-11-03 12:00');
    ($this->buy)($c, $north, '2026-11-10 12:00');           // cross-brand in November
    ($this->buy)($d, $north, '2026-10-01 12:00', ['status' => 'cancelled_by_customer']); // never a customer
    ($this->buy)($e, $north, '2026-09-15 12:00');           // an older cohort
    ($this->buy)($e, $north, '2026-10-15 12:00');

    $filter = ReportFilter::forCompany($this->kit->company->id, '2026-10-01', '2026-11-30');
    $cohorts = app(CustomerCohorts::class)->build($filter);
    [$october, $november] = $cohorts->rows;

    expect($cohorts->rows)->toHaveCount(2)
        ->and($october)->toMatchArray([
            'month' => '2026-10', 'new_customers' => 2, 'repeat' => 50.0,
            'm1' => 50.0, 'm2' => 50.0, 'm3' => null,
            'active_customers' => 3, 'cross_brand_customers' => 0, 'cross_brand_share' => 0.0,
        ])
        ->and($november)->toMatchArray([
            'month' => '2026-11', 'new_customers' => 1, 'repeat' => 100.0, 'm1' => 0.0, 'm2' => null,
            'active_customers' => 2, 'cross_brand_customers' => 1, 'cross_brand_share' => 50.0,
        ])
        ->and($cohorts->totals)->toMatchArray(['new_customers' => 3, 'repeat' => 66.7, 'm1' => 33.3, 'm2' => 50.0]);

    $summary = app(CustomerCohorts::class)->summary($filter->withRange('2026-11-01', '2026-11-30'));
    expect($summary)->toMatchArray(['new_customers' => 1, 'repeat' => 100.0, 'cross_brand' => 1, 'cross_brand_previous' => 0]);

    // Only the burger brand: A's pizza order and C's first (pizza) order are out of scope.
    $burger = app(CustomerCohorts::class)->build(ReportFilter::forBrands($this->kit->company->id, [$this->kit->brand->id], '2026-10-01', '2026-11-30'));
    expect(collect($burger->rows)->pluck('new_customers')->all())->toBe([2, 1])
        ->and(collect($burger->rows)->pluck('cross_brand_customers')->all())->toBe([0, 0]);
});

it('works out campaign ROI from sends, conversions, messaging cost and discounts', function () {
    $company = $this->kit->company->id;
    $campaign = Campaign::query()->create(['company_id' => $company, 'brand_id' => null, 'trigger' => 'win_back', 'name' => 'Win back']);
    $broadcast = Broadcast::query()->create([
        'company_id' => $company, 'brand_id' => $this->kit->brand->id, 'name' => 'Friday deal', 'status' => 'sent',
        'variants' => [['key' => 'a', 'weight' => 100, 'copy' => ['en' => ['title' => 'T', 'body' => 'B']]]],
    ]);
    $customer = ($this->customer)();
    $sentAt = CarbonImmutable::parse('2026-12-09 10:00', 'UTC');
    $message = fn (array $attributes) => CampaignMessage::query()->create([
        'customer_id' => $customer, 'company_id' => $company, 'trigger' => 'win_back', 'dedupe_key' => Str::random(8),
        'token' => Str::random(20), 'outcome' => 'sent', 'channel' => 'push', 'cost_minor' => 0, 'sent_at' => $sentAt, ...$attributes,
    ]);
    $convert = fn (CampaignMessage $m, Order $order, string $status) => CampaignConversion::query()->create([
        'order_id' => $order->id, 'campaign_message_id' => $m->id, 'via' => 'coupon', 'status' => $status,
        'revenue_minor' => $status === 'delivered' ? $order->total : 0, 'attributed_at' => $sentAt,
    ]);

    $m1 = $message(['campaign_id' => $campaign->id, 'opened_at' => $sentAt->addHour()]);
    $message(['campaign_id' => $campaign->id, 'channel' => 'whatsapp', 'cost_minor' => 35]);
    $convert($m1, ($this->buy)($customer, $this->kit->north, '2026-12-09 12:00', ['total' => 4000, 'discount' => 500]), 'delivered');

    $m3 = $message(['broadcast_id' => $broadcast->id, 'brand_id' => $this->kit->brand->id, 'branch_id' => $this->kit->north->id, 'variant' => 'a', 'trigger' => 'broadcast']);
    $m4 = $message(['broadcast_id' => $broadcast->id, 'brand_id' => $this->kit->brand->id, 'branch_id' => $this->kit->north->id, 'variant' => 'a', 'trigger' => 'broadcast']);
    $convert($m3, ($this->buy)($customer, $this->kit->north, '2026-12-10 12:00', ['total' => 3000, 'discount' => 300, 'points_discount' => 100]), 'delivered');
    $convert($m4, ($this->buy)($customer, $this->kit->north, '2026-12-10 13:00', ['status' => 'cancelled_by_customer', 'discount' => 900]), 'cancelled');

    // A message sent before the range does not count.
    $message(['campaign_id' => $campaign->id, 'cost_minor' => 999, 'sent_at' => CarbonImmutable::parse('2026-12-01 10:00', 'UTC')]);

    $roi = app(CampaignRoi::class)->build(ReportFilter::forCompany($company, '2026-12-07', '2026-12-13'));
    $rows = collect($roi->rows)->keyBy('campaign');

    expect($rows['Win back'])->toMatchArray([
        'sends' => 2, 'opens' => 1, 'orders' => 1, 'revenue' => 4000, 'messaging_cost' => 35, 'discount_given' => 500,
        'cost' => 535, 'roi' => round((4000 - 535) * 100 / 535, 1), 'cost_per_order' => 535,
    ])->and($rows['Friday deal'])->toMatchArray([
        'variant' => 'a', 'sends' => 2, 'orders' => 1, 'revenue' => 3000, 'messaging_cost' => 0, 'discount_given' => 200,
        'cost' => 200, 'roi' => 1400.0,
    ])->and($roi->totals)->toMatchArray(['sends' => 4, 'orders' => 2, 'revenue' => 7000, 'cost' => 735]);

    // A brand's view leaves the company-wide campaign out.
    $brandView = app(CampaignRoi::class)->build(ReportFilter::forBrands($company, [$this->kit->brand->id], '2026-12-07', '2026-12-13'));
    expect(collect($brandView->rows)->pluck('campaign')->all())->toBe(['Friday deal']);

    // A branch view keeps messages sent for that branch.
    $south = app(CampaignRoi::class)->build(ReportFilter::forBranches($company, [$this->kit->south->id], '2026-12-07', '2026-12-13'));
    expect($south->rows)->toBe([]);
});
