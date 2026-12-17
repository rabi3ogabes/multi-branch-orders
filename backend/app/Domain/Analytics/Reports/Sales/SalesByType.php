<?php

namespace App\Domain\Analytics\Reports\Sales;

use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;

/** Sales per order type (delivery, pickup). Counting rules: SalesReport. */
final class SalesByType extends SalesReport
{
    public function key(): string
    {
        return 'sales_type';
    }

    protected function dimension(): string
    {
        return 'order_type';
    }

    protected function buckets(ReportFilter $filter): array
    {
        $types = [];
        foreach (OrderType::cases() as $type) {
            if ($filter->type === null || $filter->type === $type) {
                $types[$type->value] = Names::code('types', $type->value);
            }
        }

        return $types;
    }

    protected function bucketOf(Order $order, ReportFilter $filter): string
    {
        return $order->type->value;
    }
}
