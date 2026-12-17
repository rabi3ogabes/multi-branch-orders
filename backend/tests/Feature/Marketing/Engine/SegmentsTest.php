<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Models\CustomerStat;
use App\Domain\Marketing\Segments\Segment;
use App\Domain\Marketing\Segments\SegmentBuilder;
use App\Domain\Marketing\Segments\SegmentQuery;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

/**
 * Five customers of one company, two brands:
 *
 *   vip      12 delivered orders, last 2 days ago, all burger house, big spend
 *   regular   4 orders, last 10 days ago, burger house + pizza place (cross-brand)
 *   newbie    1 order, 5 days ago
 *   fading    3 orders, last 45 days ago (at risk)
 *   gone      2 orders, last 120 days ago (lost)
 * plus a cancelled order for `newbie` and a customer with only a cancelled order.
 */
beforeEach(function () {
    $this->now = CarbonImmutable::parse('2026-12-17 09:00:00', 'UTC');
    $this->travelTo($this->now);
    $this->kit = OrderKit::build();

    $this->pizza = Brand::factory()->for($this->kit->company)->create(['slug' => 'pizza-place']);
    $this->pizzaBranch = Branch::factory()->for($this->pizza)->at(24.71, 46.71, 5)->create()->refresh();
    $this->pizzaCategory = Category::factory()->for($this->pizza)->create();
    $this->pizzaProduct = Product::factory()->create(['category_id' => $this->pizzaCategory->id]);
    $this->burgerCategoryId = $this->kit->burger->category_id;

    $customer = fn () => Customer::for(User::factory()->customer()->create()->refresh());
    $this->customers = [
        'vip' => $customer(), 'regular' => $customer(), 'newbie' => $customer(), 'fading' => $customer(), 'gone' => $customer(), 'none' => $customer(),
    ];

    $order = function (string $who, int $daysAgo, int $total, ?Branch $branch = null, string $status = 'delivered', ?Product $product = null) {
        $branch ??= $this->kit->north;
        $order = $this->kit->order($branch, [
            'customer_id' => $this->customers[$who]->id, 'brand_id' => $branch->brand_id, 'status' => $status,
            'total' => $total, 'created_at' => $this->now->subDays($daysAgo),
        ]);
        $product ??= $this->kit->burger;
        OrderItem::query()->create([
            'order_id' => $order->id, 'product_id' => $product->id, 'name_en' => 'x', 'name_ar' => 'x',
            'unit_price' => $total, 'quantity' => 2, 'line_total' => $total * 2, 'prep_minutes' => 5,
        ]);

        return $order;
    };

    foreach (range(1, 12) as $i) {
        $order('vip', 2 + $i, 20000, $i % 3 === 0 ? $this->kit->south : $this->kit->north);
    }
    foreach ([10, 20, 30] as $days) {
        $order('regular', $days, 5000, $this->pizzaBranch, product: $this->pizzaProduct);
    }
    $order('regular', 40, 5000);
    $order('newbie', 5, 3000, $this->kit->south);
    $order('newbie', 1, 3000, status: 'cancelled_by_customer');
    foreach ([45, 50, 55] as $days) {
        $order('fading', $days, 4000);
    }
    $order('gone', 120, 9000);
    $order('gone', 150, 9000);
    $order('none', 3, 9000, status: 'rejected');

    $this->profiled = app(SegmentBuilder::class)->run();
    $this->stat = fn (string $who) => CustomerStat::query()->where('customer_id', $this->customers[$who]->id)->first();
});

it('profiles every customer with a delivered order', function () {
    expect($this->profiled)->toBe(5)
        ->and(($this->stat)('none'))->toBeNull();
});

it('scores RFM in quintiles within the company and picks a segment', function () {
    $vip = ($this->stat)('vip');
    expect($vip->orders_total)->toBe(12)
        ->and($vip->recency_days)->toBe(3)
        ->and($vip->frequency_90d)->toBe(12)
        ->and($vip->monetary_90d_minor)->toBe(240000)
        ->and([$vip->r_score, $vip->f_score, $vip->m_score])->toBe([5, 5, 5])
        ->and($vip->rfm_segment)->toBe(Segment::Vip);

    $gone = ($this->stat)('gone');
    expect($gone->recency_days)->toBe(120)
        ->and($gone->frequency_90d)->toBe(0)
        ->and($gone->monetary_90d_minor)->toBe(0)
        ->and([$gone->r_score, $gone->f_score, $gone->m_score])->toBe([1, 1, 1])
        ->and($gone->rfm_segment)->toBe(Segment::Lost);

    $newbie = ($this->stat)('newbie');
    expect($newbie->orders_total)->toBe(1)
        ->and($newbie->r_score)->toBe(4)
        ->and($newbie->rfm_segment)->toBe(Segment::New);

    expect(($this->stat)('fading')->rfm_segment)->toBe(Segment::AtRisk)
        ->and(($this->stat)('regular')->rfm_segment)->toBe(Segment::Active);
});

it('records brands, favourites and the home branch', function () {
    $regular = ($this->stat)('regular');
    expect($regular->brand_count)->toBe(2)
        ->and($regular->brand_ids)->toEqualCanonicalizing([$this->kit->brand->id, $this->pizza->id])
        ->and($regular->orders_by_brand)->toEqual([(string) $this->pizza->id => 3, (string) $this->kit->brand->id => 1])
        ->and($regular->favorite_brand_id)->toBe($this->pizza->id)
        ->and($regular->favorite_category_id)->toBe($this->pizzaCategory->id)
        ->and($regular->home_branch_id)->toBe($this->pizzaBranch->id);

    $vip = ($this->stat)('vip');
    expect($vip->brand_count)->toBe(1)
        ->and($vip->favorite_brand_id)->toBe($this->kit->brand->id)
        ->and($vip->favorite_category_id)->toBe($this->burgerCategoryId)
        ->and($vip->home_branch_id)->toBe($this->kit->north->id);
});

it('rebuilds whole: recomputes recency and drops customers without delivered orders', function () {
    Order::withoutGlobalScopes()->where('customer_id', $this->customers['gone']->id)->update(['status' => 'refunded']);
    $this->travel(30)->days();

    expect(app(SegmentBuilder::class)->run())->toBe(4)
        ->and(($this->stat)('gone'))->toBeNull()
        ->and(($this->stat)('vip')->recency_days)->toBe(33)
        ->and(($this->stat)('newbie')->rfm_segment)->toBe(Segment::AtRisk);
});

it('turns segment definitions into customer queries', function () {
    $query = app(SegmentQuery::class);
    $company = $this->kit->company->id;
    $ids = fn (array $definition) => $query->customers($company, $definition)->orderBy('customers.id')->pluck('customers.id')->all();
    $c = fn (string ...$who) => array_map(fn ($w) => $this->customers[$w]->id, $who);

    expect($ids([]))->toBe($c('vip', 'regular', 'newbie', 'fading', 'gone'))
        ->and($ids(['segment' => ['vip', 'at_risk']]))->toBe($c('vip', 'fading'))
        ->and($ids(['segment' => ['nonsense']]))->toBe($c('vip', 'regular', 'newbie', 'fading', 'gone'))
        ->and($ids(['brand_id' => $this->pizza->id]))->toBe($c('regular'))
        ->and($ids(['brand_id' => $this->kit->brand->id, 'brand_only' => true]))->toBe($c('vip', 'newbie', 'fading', 'gone'))
        ->and($ids(['brand_id' => $this->pizza->id, 'brand_only' => true]))->toBe([])
        ->and($ids(['cross_brand' => true]))->toBe($c('regular'))
        ->and($ids(['branch_ids' => [$this->kit->south->id]]))->toBe($c('newbie'))
        ->and($ids(['favorite_category_id' => $this->pizzaCategory->id]))->toBe($c('regular'))
        ->and($ids(['min_orders' => 3]))->toBe($c('vip', 'regular', 'fading'))
        ->and($ids(['last_order_days_gt' => 30]))->toBe($c('fading', 'gone'))
        ->and($ids(['segment' => ['active', 'vip'], 'min_orders' => '5']))->toBe($c('vip'))
        ->and($query->count($company + 1000, []))->toBe(0);

    expect($query->overview($company))->toBe(['new' => 1, 'active' => 1, 'at_risk' => 1, 'lost' => 1, 'vip' => 1])
        ->and($query->overview($company, [$this->pizza->id]))->toBe(['new' => 0, 'active' => 1, 'at_risk' => 0, 'lost' => 0, 'vip' => 0]);
});

it('normalizes definitions from the admin form', function () {
    expect(SegmentQuery::normalize([
        'segment' => ['vip', 'bogus', 'vip'], 'brand_id' => '3', 'brand_only' => '1', 'cross_brand' => false,
        'branch_ids' => ['4', 0, 'x'], 'favorite_category_id' => null, 'min_orders' => '', 'last_order_days_gt' => '14', 'extra' => 1,
    ]))->toBe(['segment' => ['vip'], 'brand_id' => 3, 'brand_only' => true, 'branch_ids' => [4], 'last_order_days_gt' => 14]);
});
