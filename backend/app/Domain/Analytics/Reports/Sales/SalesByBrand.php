<?php

namespace App\Domain\Analytics\Reports\Sales;

use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Orders\Models\Order;

/** Sales per brand (every brand in scope is listed). Counting rules: SalesReport. */
final class SalesByBrand extends SalesReport
{
    public function key(): string
    {
        return 'sales_brand';
    }

    protected function dimension(): string
    {
        return 'brand';
    }

    protected function buckets(ReportFilter $filter): array
    {
        return Names::brands($filter->brandIds);
    }

    protected function bucketOf(Order $order, ReportFilter $filter): int
    {
        return $order->brand_id;
    }
}
