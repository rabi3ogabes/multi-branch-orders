<?php

namespace App\Domain\Analytics\Reports\Sales;

use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Orders\Models\Order;

/** Sales per branch (every branch in scope is listed). Counting rules: SalesReport. */
final class SalesByBranch extends SalesReport
{
    public function key(): string
    {
        return 'sales_branch';
    }

    protected function dimension(): string
    {
        return 'branch';
    }

    protected function buckets(ReportFilter $filter): array
    {
        return Names::branches($filter->branchIds);
    }

    protected function bucketOf(Order $order, ReportFilter $filter): int
    {
        return $order->branch_id;
    }
}
