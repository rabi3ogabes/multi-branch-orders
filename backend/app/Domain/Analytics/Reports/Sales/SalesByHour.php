<?php

namespace App\Domain\Analytics\Reports\Sales;

use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Orders\Models\Order;

/**
 * Sales per hour of the day, 00:00–23:00, by the hour the order was placed
 * in its own branch's timezone (so 19:00 means 7 pm at every branch).
 * Counting rules: SalesReport. Charted by orders.
 */
final class SalesByHour extends SalesReport
{
    public function key(): string
    {
        return 'sales_hour';
    }

    protected function dimension(): string
    {
        return 'hour';
    }

    protected function chartValue(): string
    {
        return 'orders';
    }

    protected function buckets(ReportFilter $filter): array
    {
        $hours = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $hours[$hour] = sprintf('%02d:00', $hour);
        }

        return $hours;
    }

    protected function bucketOf(Order $order, ReportFilter $filter): int
    {
        return (int) $order->created_at->setTimezone($this->source->timezoneOf($filter, $order->branch_id))->format('G');
    }
}
