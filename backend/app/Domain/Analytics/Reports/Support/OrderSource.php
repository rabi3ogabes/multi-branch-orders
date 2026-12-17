<?php

namespace App\Domain\Analytics\Reports\Support;

use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * The orders a report reads, and the rules every report shares.
 *
 * In range: placed (orders.created_at) on a local date between `from` and
 * `to` in the order's own branch's timezone. Branches are grouped by
 * timezone and each group gets its exact UTC window, so the date cut is
 * done by the database on SQLite and PostgreSQL alike; hour and weekday
 * buckets are worked out in PHP from the branch's timezone.
 *
 * Counting rules (documented once, used everywhere):
 * - revenue: delivered orders only (status `delivered`), their `total`
 *   (after discounts, including the delivery fee). A refunded order is not
 *   revenue; a cancelled one never is.
 * - cancelled: rejected, cancelled by the customer or the branch, or failed
 *   delivery.
 * - placed: every order in range, whatever its status.
 */
final class OrderSource
{
    /** @var array<string, array<int, string>> */
    private array $timezones = [];

    /**
     * Orders in range for the filter's branches, channel and type. Tenant
     * global scopes are bypassed: the filter is the scope.
     *
     * @return Builder<Order>
     */
    public function query(ReportFilter $filter): Builder
    {
        $query = Order::withoutGlobalScopes()
            ->where(fn (Builder $q) => $this->window($q->getQuery(), $filter, 'orders.branch_id', 'orders.created_at'));

        if ($filter->channel !== null) {
            $query->where('orders.channel', $filter->channel->value);
        }
        if ($filter->type !== null) {
            $query->where('orders.type', $filter->type->value);
        }

        return $query;
    }

    /**
     * Limits rows to the filter's branches and, per branch timezone, to the
     * local-date range on a UTC timestamp column.
     */
    public function window(QueryBuilder $query, ReportFilter $filter, string $branchColumn, string $timeColumn): void
    {
        $groups = $this->groups($filter);
        if ($groups === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (QueryBuilder $any) use ($groups, $filter, $branchColumn, $timeColumn) {
            foreach ($groups as $timezone => $branchIds) {
                $any->orWhere(fn (QueryBuilder $group) => $group
                    ->whereIn($branchColumn, $branchIds)
                    ->where($timeColumn, '>=', $filter->start($timezone)->utc())
                    ->where($timeColumn, '<', $filter->end($timezone)->utc()));
            }
        });
    }

    /**
     * Branch id → timezone for the filter's branches.
     *
     * @return array<int, string>
     */
    public function timezones(ReportFilter $filter): array
    {
        $key = implode(',', $filter->branchIds);

        return $this->timezones[$key] ??= $filter->branchIds === [] ? [] : DB::table('branches')
            ->whereIn('id', $filter->branchIds)
            ->pluck('timezone', 'id')
            ->mapWithKeys(fn (mixed $timezone, int|string $id) => [(int) $id => is_string($timezone) && $timezone !== '' ? $timezone : 'UTC'])
            ->all();
    }

    public function timezoneOf(ReportFilter $filter, int $branchId): string
    {
        return $this->timezones($filter)[$branchId] ?? $filter->timezone;
    }

    public static function isRevenue(Order $order): bool
    {
        return $order->status === OrderStatus::Delivered;
    }

    public static function isCancelled(Order $order): bool
    {
        return $order->status->isCancellation() || $order->status === OrderStatus::FailedDelivery;
    }

    /** @return list<string> */
    public static function cancelledStatuses(): array
    {
        return [
            OrderStatus::Rejected->value, OrderStatus::CancelledByCustomer->value,
            OrderStatus::CancelledByBranch->value, OrderStatus::FailedDelivery->value,
        ];
    }

    /**
     * @return array<string, list<int>> timezone → branch ids
     */
    private function groups(ReportFilter $filter): array
    {
        $groups = [];
        foreach ($this->timezones($filter) as $branchId => $timezone) {
            $groups[$timezone][] = $branchId;
        }

        return $groups;
    }
}
