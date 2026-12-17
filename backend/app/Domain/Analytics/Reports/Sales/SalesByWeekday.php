<?php

namespace App\Domain\Analytics\Reports\Sales;

use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Orders\Models\Order;

/**
 * Sales per weekday, Monday first, by the local day the order was placed
 * in its own branch's timezone. Counting rules: SalesReport. Charted by orders.
 */
final class SalesByWeekday extends SalesReport
{
    public function key(): string
    {
        return 'sales_weekday';
    }

    protected function dimension(): string
    {
        return 'weekday';
    }

    protected function chartValue(): string
    {
        return 'orders';
    }

    protected function buckets(ReportFilter $filter): array
    {
        $days = [];
        for ($day = 1; $day <= 7; $day++) {
            $days[$day] = __('reports.weekdays.'.$day);
        }

        return $days;
    }

    protected function bucketOf(Order $order, ReportFilter $filter): int
    {
        return (int) $order->created_at->setTimezone($this->source->timezoneOf($filter, $order->branch_id))->format('N');
    }
}
