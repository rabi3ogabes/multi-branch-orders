<?php

namespace App\Domain\Analytics\Reports\Sales;

use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Orders\Enums\OrderChannel;
use App\Domain\Orders\Models\Order;

/** Sales per ordering channel (app, web, WhatsApp, POS). Counting rules: SalesReport. */
final class SalesByChannel extends SalesReport
{
    public function key(): string
    {
        return 'sales_channel';
    }

    protected function dimension(): string
    {
        return 'channel';
    }

    protected function buckets(ReportFilter $filter): array
    {
        $channels = [];
        foreach (OrderChannel::cases() as $channel) {
            if ($filter->channel === null || $filter->channel === $channel) {
                $channels[$channel->value] = Names::code('channels', $channel->value);
            }
        }

        return $channels;
    }

    protected function bucketOf(Order $order, ReportFilter $filter): string
    {
        return $order->channel->value;
    }
}
