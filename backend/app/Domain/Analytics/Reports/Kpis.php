<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Analytics\Reports\Support\OrderSource;
use App\Domain\Analytics\Reports\Support\Stats;
use App\Domain\Orders\Enums\ActorType;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The headline numbers for a filter, including the Part 5 success KPIs.
 * Same counting rules as the reports they come from:
 *
 * - orders / delivered / cancelled / revenue / AOV: as SalesReport;
 * - auto accept (KPI ≥ 90%): of orders placed in range that were accepted,
 *   the share whose acceptance event was recorded by the system (branch
 *   auto-accept) rather than a person;
 * - accept seconds (KPI < 60 s): mean placed (`pending_since`, else
 *   `created_at`) → `accepted_at` of accepted orders;
 * - on time / driver wait / food wait: DeliveryTimes totals;
 * - rating: mean `food_stars` of ratings on orders placed in range;
 * - marketing cost per order (KPI ≈ 0): messaging cost of campaign messages
 *   sent in range ÷ delivered orders (CampaignRoi);
 * - repeat (KPI ≥ 40%) and cross-brand customers (KPI: growing): from
 *   CustomerCohorts::summary.
 */
final class Kpis
{
    public function __construct(
        private readonly OrderSource $source,
        private readonly DeliveryTimes $delivery,
        private readonly CampaignRoi $campaigns,
        private readonly CustomerCohorts $cohorts,
    ) {}

    /**
     * @return array{
     *     orders: int, delivered: int, cancelled: int, revenue: int, aov: int, cancel_rate: float|null,
     *     auto_accept: float|null, accept_seconds: float|null, on_time: float|null,
     *     driver_wait: float|null, food_wait: float|null, rating: float|null, ratings: int,
     *     marketing_cost: int, marketing_cost_per_order: int|null,
     *     repeat: float|null, new_customers: int, cross_brand: int, cross_brand_previous: int
     * }
     */
    public function measure(ReportFilter $filter, bool $customers = true, bool $marketing = true): array
    {
        $counts = ['orders' => 0, 'delivered' => 0, 'cancelled' => 0, 'revenue' => 0, 'accepted' => 0, 'auto' => 0];
        $acceptSeconds = [];
        $stars = [];

        $this->source->query($filter)
            ->select(['id', 'status', 'total', 'created_at', 'pending_since', 'accepted_at'])
            ->chunkById(1000, function (Collection $orders) use (&$counts, &$acceptSeconds, &$stars) {
                $ids = $orders->modelKeys();
                $auto = DB::table('order_events')
                    ->whereIn('order_id', $ids)
                    ->where('to_status', OrderStatus::Accepted->value)
                    ->where('actor_type', ActorType::System->value)
                    ->distinct()
                    ->pluck('order_id')
                    ->map(fn (mixed $id) => (int) $id)
                    ->flip();
                foreach (DB::table('ratings')->whereIn('order_id', $ids)->pluck('food_stars') as $star) {
                    $stars[] = (int) $star;
                }

                /** @var Order $order */
                foreach ($orders as $order) {
                    $counts['orders']++;
                    if (OrderSource::isRevenue($order)) {
                        $counts['delivered']++;
                        $counts['revenue'] += $order->total;
                    } elseif (OrderSource::isCancelled($order)) {
                        $counts['cancelled']++;
                    }
                    if ($order->accepted_at !== null) {
                        $counts['accepted']++;
                        $counts['auto'] += $auto->has($order->id) ? 1 : 0;
                        $acceptSeconds[] = max(0, ($order->pending_since ?? $order->created_at)->diffInSeconds($order->accepted_at));
                    }
                }
            }, 'orders.id', 'id');

        $delivery = DeliveryTimes::measure(DeliveryTimes::merge($this->delivery->samples($filter)));
        $marketingCost = $marketing ? (int) ($this->campaigns->build($filter)->totals['messaging_cost'] ?? 0) : 0;
        $cohorts = $customers ? $this->cohorts->summary($filter) : ['repeat' => null, 'new_customers' => 0, 'cross_brand' => 0, 'cross_brand_previous' => 0];

        return [
            'orders' => $counts['orders'],
            'delivered' => $counts['delivered'],
            'cancelled' => $counts['cancelled'],
            'revenue' => $counts['revenue'],
            'aov' => Stats::perUnit($counts['revenue'], $counts['delivered']),
            'cancel_rate' => Stats::pct($counts['cancelled'], $counts['orders']),
            'auto_accept' => Stats::pct($counts['auto'], $counts['accepted']),
            'accept_seconds' => Stats::avg($acceptSeconds, 0),
            'on_time' => is_float($delivery['on_time']) ? $delivery['on_time'] : null,
            'driver_wait' => is_float($delivery['driver_wait_avg']) ? $delivery['driver_wait_avg'] : null,
            'food_wait' => is_float($delivery['food_wait_avg']) ? $delivery['food_wait_avg'] : null,
            'rating' => Stats::avg($stars, 2),
            'ratings' => count($stars),
            'marketing_cost' => $marketingCost,
            'marketing_cost_per_order' => $counts['delivered'] > 0 ? Stats::perUnit($marketingCost, $counts['delivered']) : null,
            'repeat' => $cohorts['repeat'],
            'new_customers' => $cohorts['new_customers'],
            'cross_brand' => $cohorts['cross_brand'],
            'cross_brand_previous' => $cohorts['cross_brand_previous'],
        ];
    }
}
