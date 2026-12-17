<?php

use App\Domain\Analytics\Reports\CancellationReasons;
use App\Domain\Analytics\Reports\DeliveryTimes;
use App\Domain\Analytics\Reports\DriverPerformance;
use App\Domain\Analytics\Reports\Kpis;
use App\Domain\Analytics\Reports\PrepTimeAccuracy;
use App\Domain\Analytics\Reports\ProductMix;
use App\Domain\Analytics\Reports\ProductMixByCategory;
use App\Domain\Analytics\Reports\ReportCatalog;
use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Analytics\Reports\Sales\SalesByBranch;
use App\Domain\Analytics\Reports\Sales\SalesByBrand;
use App\Domain\Analytics\Reports\Sales\SalesByChannel;
use App\Domain\Analytics\Reports\Sales\SalesByHour;
use App\Domain\Analytics\Reports\Sales\SalesByType;
use App\Domain\Analytics\Reports\Sales\SalesByWeekday;
use App\Domain\Orders\Enums\OrderChannel;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Analytics\Reports\ReportWorld;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-16 10:00:00');
    $this->w = ReportWorld::build();
    $this->filter = ReportFilter::forCompany($this->w->kit->company->id, ReportWorld::FROM, ReportWorld::TO);
    $this->row = fn ($result, string $column, string $label) => collect($result->rows)->firstWhere($column, $label);
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('reconciles every sales split with the raw orders', function () {
    $raw = collect($this->w->inRange());
    $delivered = $raw->filter(fn (Order $o) => $o->status === OrderStatus::Delivered);
    $cancelled = $raw->filter(fn (Order $o) => in_array($o->status->value, ['rejected', 'cancelled_by_customer', 'cancelled_by_branch', 'failed_delivery'], true));

    // The edges: N5 and N7 fall outside the range in Riyadh; S1 is inside on UTC.
    expect($raw->pluck('id')->sort()->values()->all())->toBe(collect($this->w->orders)->except(['N5', 'N7'])->pluck('id')->sort()->values()->all());

    foreach ([SalesByBrand::class, SalesByBranch::class, SalesByHour::class, SalesByWeekday::class, SalesByChannel::class, SalesByType::class] as $class) {
        $result = app($class)->build($this->filter);
        $totals = $result->totals;

        expect($totals['orders'])->toBe($raw->count(), $class)
            ->and($totals['delivered'])->toBe($delivered->count(), $class)
            ->and($totals['cancelled'])->toBe($cancelled->count(), $class)
            ->and($totals['revenue'])->toBe((int) $delivered->sum('total'), $class)
            ->and($totals['delivery_fees'])->toBe((int) $delivered->sum('delivery_fee'), $class)
            ->and(array_sum(array_column($result->rows, 'revenue')))->toBe($totals['revenue'], $class)
            ->and(array_sum(array_column($result->rows, 'orders')))->toBe($totals['orders'], $class);
    }

    // N1 + N2 + N6 + S1 + E1; the refund (S2) and cancellations earn nothing.
    $totals = app(SalesByBrand::class)->build($this->filter)->totals;
    expect($totals['revenue'])->toBe(5000 + 6200 + 5000 + 5000 + 8000)
        ->and($totals['orders'])->toBe(9)
        ->and($totals['cancelled'])->toBe(3)
        ->and($totals['aov'])->toBe((int) round(29200 / 5));
});

it('splits by brand and branch, listing branches without orders', function () {
    $brands = app(SalesByBrand::class)->build($this->filter);
    expect(($this->row)($brands, 'brand', 'Pizza Palace'))->toMatchArray(['orders' => 2, 'delivered' => 1, 'cancelled' => 1, 'revenue' => 8000, 'share' => round(8000 * 100 / 29200, 1)]);

    $branches = app(SalesByBranch::class)->build($this->filter);
    expect(($this->row)($branches, 'branch', 'East'))->toMatchArray(['orders' => 2, 'revenue' => 8000])
        ->and(($this->row)($branches, 'branch', $this->w->kit->south->name_en))->toMatchArray(['orders' => 2, 'delivered' => 1, 'revenue' => 5000]);
});

it('buckets hours and weekdays in each branch’s own timezone', function () {
    $hours = app(SalesByHour::class)->build($this->filter);
    expect($hours->rows)->toHaveCount(24)
        // N2: 21:30 UTC = 00:30 Riyadh.
        ->and(($this->row)($hours, 'hour', '00:00'))->toMatchArray(['orders' => 1, 'revenue' => 6200])
        // N6: 20:59 UTC = 23:59 Riyadh.
        ->and(($this->row)($hours, 'hour', '23:00'))->toMatchArray(['orders' => 1, 'revenue' => 5000])
        // S1: 22:30 UTC on a UTC branch.
        ->and(($this->row)($hours, 'hour', '22:00'))->toMatchArray(['orders' => 1, 'revenue' => 5000])
        // N1: 09:00 UTC = 12:00 Riyadh; S2 (refunded, no revenue) 12:00 on UTC.
        ->and(($this->row)($hours, 'hour', '12:00'))->toMatchArray(['orders' => 2, 'revenue' => 5000])
        ->and(($this->row)($hours, 'hour', '09:00')['orders'])->toBe(0);

    $days = app(SalesByWeekday::class)->build($this->filter);
    // N2 is Friday the 11th locally, not Thursday the 10th as in UTC (E2 failed that Friday too).
    expect(($this->row)($days, 'weekday', 'Friday'))->toMatchArray(['orders' => 2, 'revenue' => 6200, 'cancelled' => 1])
        ->and(($this->row)($days, 'weekday', 'Thursday'))->toMatchArray(['orders' => 0])
        ->and(($this->row)($days, 'weekday', 'Sunday'))->toMatchArray(['orders' => 2, 'revenue' => 10000]);
});

it('filters by channel and order type', function () {
    $whatsapp = app(SalesByBranch::class)->build($this->filter->withChannelAndType(OrderChannel::WhatsApp, null));
    expect($whatsapp->totals)->toMatchArray(['orders' => 1, 'revenue' => 8000]);

    $types = app(SalesByType::class)->build($this->filter);
    expect(($this->row)($types, 'order_type', 'Pickup'))->toMatchArray(['orders' => 2, 'revenue' => 11200]);
});

it('narrows to one branch with the branch filter', function () {
    $north = ReportFilter::forBranches($this->w->kit->company->id, [$this->w->kit->north->id], ReportWorld::FROM, ReportWorld::TO);
    $totals = app(SalesByBranch::class)->build($north)->totals;

    expect($totals)->toMatchArray(['orders' => 5, 'delivered' => 3, 'cancelled' => 2, 'revenue' => 16200]);
});

it('reconciles the product mix with the delivered orders’ item lines', function () {
    $mix = app(ProductMix::class)->build($this->filter);
    $deliveredIds = collect($this->w->inRange())->filter(fn (Order $o) => $o->status === OrderStatus::Delivered)->pluck('id');
    $lines = OrderItem::query()->whereIn('order_id', $deliveredIds)->get();

    expect($mix->totals['revenue'])->toBe((int) $lines->sum('line_total'))
        ->and($mix->totals['revenue'])->toBe((int) Order::withoutGlobalScopes()->whereIn('id', $deliveredIds)->sum('subtotal'))
        ->and($mix->totals['quantity'])->toBe((int) $lines->sum('quantity'));

    // The cancelled N3 burger is not counted.
    $burger = ($this->row)($mix, 'product', 'Classic Burger');
    expect($burger)->toMatchArray(['quantity' => 1 + 2 + 1 + 2, 'orders' => 4, 'revenue' => 3000 + 6200 + 2600 + 5000])
        ->and($mix->rows[0]['product'])->toBe('Classic Burger')
        ->and(($this->row)($mix, 'product', 'Margherita'))->toMatchArray(['quantity' => 2, 'revenue' => 7000, 'brand' => 'Pizza Palace', 'category' => 'Pizzas']);

    $categories = app(ProductMixByCategory::class)->build($this->filter);
    expect($categories->totals['revenue'])->toBe($mix->totals['revenue'])
        ->and(($this->row)($categories, 'category', 'Pizzas'))->toMatchArray(['products' => 1, 'revenue' => 7000]);
});

it('measures prep-time accuracy: MAE, bias and share within ±5 min', function () {
    $prep = app(PrepTimeAccuracy::class)->build($this->filter);
    $north = ($this->row)($prep, 'branch', $this->w->kit->north->name_en);

    // Errors: N1 +2, N2 −1, N6 +8.
    expect($north)->toMatchArray([
        'measured' => 3, 'avg_predicted' => round(34 / 3, 1), 'avg_actual' => round(43 / 3, 1),
        'mae' => round(11 / 3, 2), 'bias' => 3.0, 'within_tolerance' => 66.7, 'late_share' => 33.3,
    ])->and($prep->totals['measured'])->toBe(3)
        ->and(($this->row)($prep, 'branch', 'East')['measured'])->toBe(0);
});

it('breaks delivery time into steps with averages, p90 and waits', function () {
    $times = app(DeliveryTimes::class)->build($this->filter);
    $north = ($this->row)($times, 'branch', $this->w->kit->north->name_en);

    // N1: accept 0.5, prep 12, ready→pickup 1.5, ride 21, total 35, driver wait 4, food wait 0 (driver first), on time.
    // N6: accept 1, prep 20, ready→pickup 7, ride 23, total 51, driver wait 2, food wait 5, late.
    expect($north)->toMatchArray([
        'orders' => 2,
        'to_accept_avg' => 0.8, 'to_accept_p90' => 1.0,
        'prep_avg' => 16.0, 'prep_p90' => 20.0,
        'to_pickup_avg' => 4.3, 'to_pickup_p90' => 7.0,
        'ride_avg' => 22.0, 'ride_p90' => 23.0,
        'total_avg' => 43.0, 'total_p90' => 51.0,
        'driver_wait_avg' => 3.0, 'food_wait_avg' => 2.5,
        'on_time' => 50.0,
    ])->and($times->totals['orders'])->toBe(3) // E1 too, which has no timeline
        ->and($times->totals['driver_wait_avg'])->toBe(3.0);
});

it('scores drivers on deliveries, on-time, ratings, offers and cash', function () {
    $drivers = app(DriverPerformance::class)->build($this->filter);

    // Trip 2's offers were made at 00:15 on the 14th in Riyadh, after the range:
    // trip 1 has one accepted, one expired and one withdrawn (not held against the driver).
    expect($drivers->rows)->toHaveCount(1)
        ->and($drivers->rows[0])->toMatchArray([
            'deliveries' => 2, 'on_time' => 50.0, 'avg_delivery' => 22.0, 'avg_rating' => 4.0, 'ratings' => 1,
            'offers' => 3, 'acceptance_rate' => 50.0, 'cash_collected' => 5000,
        ]);
});

it('explains cancellations by who and why with the revenue lost', function () {
    $cancellations = app(CancellationReasons::class)->build($this->filter);

    expect($cancellations->totals)->toMatchArray(['orders' => 3, 'lost_revenue' => 3000 + 2000 + 2500])
        ->and(($this->row)($cancellations, 'reason', 'Out of stock'))->toMatchArray(['who' => 'Branch staff', 'status' => 'Cancelled by branch', 'orders' => 1, 'lost_revenue' => 3000])
        ->and(($this->row)($cancellations, 'reason', 'Not accepted in time'))->toMatchArray(['who' => 'System', 'lost_revenue' => 2000])
        ->and(($this->row)($cancellations, 'reason', 'Customer unreachable'))->toMatchArray(['who' => 'Driver', 'status' => 'Failed delivery', 'share' => 33.3]);
});

it('computes the headline KPIs from the same orders', function () {
    $kpis = app(Kpis::class)->measure($this->filter);

    expect($kpis)->toMatchArray([
        'orders' => 9, 'delivered' => 5, 'cancelled' => 3, 'revenue' => 29200,
        'auto_accept' => round(100 / 3, 1), // N1 by the system, N2 and N6 by staff
        'accept_seconds' => 50.0,           // 30, 60, 60
        'on_time' => 50.0, 'driver_wait' => 3.0, 'food_wait' => 2.5, 'rating' => 5.0, 'ratings' => 1,
    ]);
});

it('builds every report of the catalog', function () {
    foreach (ReportCatalog::keys() as $key) {
        $result = app(ReportCatalog::class)->build($key, $this->filter);
        expect($result->key)->toBe($key)->and($result->columns)->not->toBeEmpty();
    }
});
