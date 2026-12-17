<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Analytics\Reports\Support\Column;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Analytics\Reports\Support\OrderSource;
use App\Domain\Analytics\Reports\Support\ReportResult;
use App\Domain\Analytics\Reports\Support\Stats;
use App\Domain\Orders\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Why orders were lost. Counts orders placed in range whose final status is
 * rejected, cancelled by the customer or the branch, or failed delivery
 * (refunds after delivery are not cancellations).
 *
 * - who: the actor of the order event that moved it into that status
 *   (customer, staff, system — e.g. not accepted in time — or driver);
 * - reason: `cancel_reason` (given on reject/cancel), else `failed_reason`
 *   (failed delivery), else "unspecified";
 * - share: of all cancelled orders in range;
 * - lost revenue: the cancelled orders' `total`.
 *
 * One row per who × status × reason, most frequent first.
 */
final class CancellationReasons implements Report
{
    public function __construct(private readonly OrderSource $source) {}

    public function key(): string
    {
        return 'cancellations';
    }

    public function build(ReportFilter $filter): ReportResult
    {
        /** @var array<string, array{who: string, status: string, reason: string|null, orders: int, lost: int}> $groups */
        $groups = [];

        $this->source->query($filter)
            ->whereIn('orders.status', OrderSource::cancelledStatuses())
            ->select(['id', 'status', 'total', 'cancel_reason', 'failed_reason'])
            ->chunkById(500, function (Collection $orders) use (&$groups) {
                $actors = [];
                DB::table('order_events')
                    ->whereIn('order_id', $orders->modelKeys())
                    ->whereIn('to_status', OrderSource::cancelledStatuses())
                    ->orderBy('id')
                    ->get(['order_id', 'to_status', 'actor_type'])
                    ->each(function (object $event) use (&$actors) {
                        $actors[(int) $event->order_id.'|'.$event->to_status] = (string) $event->actor_type;
                    });

                /** @var Order $order */
                foreach ($orders as $order) {
                    $who = $actors[$order->id.'|'.$order->status->value] ?? 'unknown';
                    $reason = $order->cancel_reason ?? $order->failed_reason;
                    $key = $who.'|'.$order->status->value.'|'.($reason ?? '');
                    $groups[$key] ??= ['who' => $who, 'status' => $order->status->value, 'reason' => $reason, 'orders' => 0, 'lost' => 0];
                    $groups[$key]['orders']++;
                    $groups[$key]['lost'] += $order->total;
                }
            }, 'orders.id', 'id');

        $total = (int) array_sum(array_column($groups, 'orders'));
        $lost = (int) array_sum(array_column($groups, 'lost'));
        $rows = [];
        foreach ($groups as $group) {
            $rows[] = [
                'who' => Names::code('actors', $group['who']),
                'status' => Names::code('statuses', $group['status']),
                'reason' => Names::code('cancel_reasons', $group['reason']),
                'orders' => $group['orders'],
                'share' => Stats::pct($group['orders'], $total),
                'lost_revenue' => $group['lost'],
            ];
        }
        usort($rows, fn (array $a, array $b) => [$b['orders'], $b['lost_revenue'], $a['reason']] <=> [$a['orders'], $a['lost_revenue'], $b['reason']]);

        return new ReportResult(
            key: $this->key(),
            filter: $filter,
            columns: [Column::text('who'), Column::text('status'), Column::text('reason'), Column::int('orders'), Column::percent('share'), Column::money('lost_revenue')],
            rows: $rows,
            totals: ['who' => Names::total(), 'status' => null, 'reason' => null, 'orders' => $total, 'share' => $total > 0 ? 100.0 : null, 'lost_revenue' => $lost],
            currency: $filter->currency,
            chart: ['label' => 'reason', 'value' => 'orders'],
        );
    }
}
