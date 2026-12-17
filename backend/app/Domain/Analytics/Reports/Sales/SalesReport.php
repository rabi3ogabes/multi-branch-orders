<?php

namespace App\Domain\Analytics\Reports\Sales;

use App\Domain\Analytics\Reports\Report;
use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Analytics\Reports\Support\Column;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Analytics\Reports\Support\OrderSource;
use App\Domain\Analytics\Reports\Support\ReportResult;
use App\Domain\Analytics\Reports\Support\Stats;
use App\Domain\Orders\Models\Order;

/**
 * Sales split by one dimension. Counts every order placed in range (see
 * OrderSource for "in range"):
 *
 * - orders: placed, any status;
 * - delivered / cancelled: by final status (cancelled = rejected, cancelled
 *   by customer or branch, failed delivery);
 * - revenue: sum of `total` of delivered orders (after discounts, delivery
 *   fee included); refunded and cancelled orders are not revenue;
 * - discount / delivery fees: of delivered orders;
 * - AOV: revenue ÷ delivered orders;
 * - share: the row's revenue as a percent of the total revenue.
 *
 * Totals are the plain sums of the rows, so they equal the sums over the
 * raw orders.
 */
abstract class SalesReport implements Report
{
    public function __construct(protected readonly OrderSource $source) {}

    /** The label column's key. */
    abstract protected function dimension(): string;

    /**
     * Buckets shown even when empty, in display order: key → label.
     *
     * @return array<int|string, string>
     */
    abstract protected function buckets(ReportFilter $filter): array;

    /** The bucket an order falls in. */
    abstract protected function bucketOf(Order $order, ReportFilter $filter): int|string;

    /** The column the page charts. */
    protected function chartValue(): string
    {
        return 'revenue';
    }

    /** Label for a bucket met in the data but not pre-listed. */
    protected function labelOf(int|string $bucket): string
    {
        return (string) $bucket;
    }

    public function build(ReportFilter $filter): ReportResult
    {
        $rows = [];
        foreach ($this->buckets($filter) as $bucket => $label) {
            $rows[$bucket] = $this->emptyRow($label);
        }

        $this->source->query($filter)
            ->select(['id', 'brand_id', 'branch_id', 'channel', 'type', 'status', 'total', 'discount', 'delivery_fee', 'created_at'])
            ->lazyById(1000, 'id')
            ->each(function (Order $order) use (&$rows, $filter) {
                $bucket = $this->bucketOf($order, $filter);
                $rows[$bucket] ??= $this->emptyRow($this->labelOf($bucket));
                $rows[$bucket]['orders']++;

                if (OrderSource::isRevenue($order)) {
                    $rows[$bucket]['delivered']++;
                    $rows[$bucket]['revenue'] += $order->total;
                    $rows[$bucket]['discount'] += $order->discount;
                    $rows[$bucket]['delivery_fees'] += $order->delivery_fee;
                } elseif (OrderSource::isCancelled($order)) {
                    $rows[$bucket]['cancelled']++;
                }
            });

        $revenue = (int) array_sum(array_column($rows, 'revenue'));
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                $this->dimension() => $row['label'],
                'orders' => $row['orders'],
                'delivered' => $row['delivered'],
                'cancelled' => $row['cancelled'],
                'revenue' => $row['revenue'],
                'discount' => $row['discount'],
                'delivery_fees' => $row['delivery_fees'],
                'aov' => Stats::perUnit($row['revenue'], $row['delivered']),
                'share' => Stats::pct($row['revenue'], $revenue),
            ];
        }

        $sum = fn (string $key) => (int) array_sum(array_column($out, $key));
        $delivered = $sum('delivered');

        return new ReportResult(
            key: $this->key(),
            filter: $filter,
            columns: [
                Column::text($this->dimension()),
                Column::int('orders'),
                Column::int('delivered'),
                Column::int('cancelled'),
                Column::money('revenue'),
                Column::money('discount'),
                Column::money('delivery_fees'),
                Column::money('aov'),
                Column::percent('share'),
            ],
            rows: $out,
            totals: [
                $this->dimension() => Names::total(),
                'orders' => $sum('orders'),
                'delivered' => $delivered,
                'cancelled' => $sum('cancelled'),
                'revenue' => $revenue,
                'discount' => $sum('discount'),
                'delivery_fees' => $sum('delivery_fees'),
                'aov' => Stats::perUnit($revenue, $delivered),
                'share' => $revenue > 0 ? 100.0 : null,
            ],
            currency: $filter->currency,
            chart: ['label' => $this->dimension(), 'value' => $this->chartValue()],
        );
    }

    /**
     * @return array{label: string, orders: int, delivered: int, cancelled: int, revenue: int, discount: int, delivery_fees: int}
     */
    private function emptyRow(string $label): array
    {
        return ['label' => $label, 'orders' => 0, 'delivered' => 0, 'cancelled' => 0, 'revenue' => 0, 'discount' => 0, 'delivery_fees' => 0];
    }
}
