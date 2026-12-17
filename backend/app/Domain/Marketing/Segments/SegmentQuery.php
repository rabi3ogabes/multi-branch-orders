<?php

namespace App\Domain\Marketing\Segments;

use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Models\CustomerStat;
use App\Domain\Orders\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Turns a segment definition into the customers it names, from the nightly
 * customer_stats of one company. Every key is optional and they combine with
 * AND:
 *
 *   segment               list of Segment values (new, active, at_risk, lost, vip)
 *   brand_id              has a delivered order from this brand
 *   brand_only            orders from one brand only (that brand, with brand_id)
 *   cross_brand           orders from two brands or more
 *   branch_ids            home branch (delivery area) is one of these
 *   favorite_category_id  orders this menu category most
 *   min_orders            at least this many delivered orders
 *   last_order_days_gt    last delivered order more than N days ago
 *
 * Used by broadcasts (audience) and the admin's live audience count.
 */
final class SegmentQuery
{
    /**
     * @param  array<string, mixed>|null  $definition
     * @return Builder<Customer>
     */
    public function customers(int $companyId, ?array $definition): Builder
    {
        $definition = self::normalize($definition);

        return Customer::query()->whereIn('customers.id', function (QueryBuilder $stats) use ($companyId, $definition): void {
            $this->filter($stats->select('customer_stats.customer_id')->from('customer_stats'), $companyId, $definition);
        });
    }

    /** @param array<string, mixed>|null $definition */
    public function count(int $companyId, ?array $definition): int
    {
        return $this->customers($companyId, $definition)->count();
    }

    /**
     * Customers per segment for one company (every segment present, 0 if empty).
     *
     * @param  list<int>|null  $brandIds  only customers who ordered from these brands
     * @return array<string, int>
     */
    public function overview(int $companyId, ?array $brandIds = null): array
    {
        $counts = CustomerStat::query()
            ->where('company_id', $companyId)
            ->when($brandIds !== null, fn (Builder $q) => $q->whereExists(fn (QueryBuilder $orders) => $orders
                ->selectRaw('1')->from('orders')
                ->whereColumn('orders.customer_id', 'customer_stats.customer_id')
                ->where('orders.company_id', $companyId)
                ->whereIn('orders.brand_id', $brandIds === [] ? [0] : $brandIds)
                ->where('orders.status', OrderStatus::Delivered->value)))
            ->groupBy('rfm_segment')
            ->selectRaw('rfm_segment, count(*) as n')
            ->pluck('n', 'rfm_segment')
            ->all();

        $overview = [];
        foreach (Segment::cases() as $segment) {
            $overview[$segment->value] = (int) ($counts[$segment->value] ?? 0);
        }

        return $overview;
    }

    /**
     * A clean definition: known keys only, right types, empty filters dropped.
     *
     * @param  array<string, mixed>|null  $definition
     * @return array{segment?: list<string>, brand_id?: int, brand_only?: true, cross_brand?: true, branch_ids?: list<int>, favorite_category_id?: int, min_orders?: int, last_order_days_gt?: int}
     */
    public static function normalize(?array $definition): array
    {
        $definition ??= [];
        $clean = [];

        $segments = array_values(array_filter(
            array_map(fn ($s) => is_string($s) ? $s : (string) (is_scalar($s) ? $s : ''), (array) ($definition['segment'] ?? [])),
            fn (string $s) => Segment::tryFrom($s) !== null,
        ));
        if ($segments !== []) {
            $clean['segment'] = array_values(array_unique($segments));
        }

        foreach (['brand_id', 'favorite_category_id'] as $key) {
            $id = self::positive($definition[$key] ?? null);
            if ($id !== null) {
                $clean[$key] = $id;
            }
        }

        foreach (['brand_only', 'cross_brand'] as $key) {
            if (filter_var($definition[$key] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $clean[$key] = true;
            }
        }

        $branches = array_values(array_unique(array_filter(array_map(
            fn ($id) => self::positive($id),
            (array) ($definition['branch_ids'] ?? []),
        ))));
        if ($branches !== []) {
            $clean['branch_ids'] = $branches;
        }

        foreach (['min_orders', 'last_order_days_gt'] as $key) {
            $value = $definition[$key] ?? null;
            if (is_numeric($value) && (int) $value >= 0) {
                $clean[$key] = (int) $value;
            }
        }

        return $clean;
    }

    /**
     * @param  array{segment?: list<string>, brand_id?: int, brand_only?: true, cross_brand?: true, branch_ids?: list<int>, favorite_category_id?: int, min_orders?: int, last_order_days_gt?: int}  $d
     */
    private function filter(QueryBuilder $q, int $companyId, array $d): void
    {
        $q->where('customer_stats.company_id', $companyId);

        if (isset($d['segment'])) {
            $q->whereIn('customer_stats.rfm_segment', $d['segment']);
        }

        $brandId = $d['brand_id'] ?? null;
        if (isset($d['brand_only'])) {
            $q->where('customer_stats.brand_count', 1);
            if ($brandId !== null) {
                $q->where('customer_stats.favorite_brand_id', $brandId);
            }
        } elseif ($brandId !== null) {
            $q->whereExists(fn (QueryBuilder $orders) => $orders
                ->selectRaw('1')->from('orders')
                ->whereColumn('orders.customer_id', 'customer_stats.customer_id')
                ->where('orders.company_id', $companyId)
                ->where('orders.brand_id', $brandId)
                ->where('orders.status', OrderStatus::Delivered->value));
        }

        if (isset($d['cross_brand'])) {
            $q->where('customer_stats.brand_count', '>=', 2);
        }
        if (isset($d['branch_ids'])) {
            $q->whereIn('customer_stats.home_branch_id', $d['branch_ids']);
        }
        if (isset($d['favorite_category_id'])) {
            $q->where('customer_stats.favorite_category_id', $d['favorite_category_id']);
        }
        if (isset($d['min_orders'])) {
            $q->where('customer_stats.orders_total', '>=', $d['min_orders']);
        }
        if (isset($d['last_order_days_gt'])) {
            $q->where('customer_stats.recency_days', '>', $d['last_order_days_gt']);
        }
    }

    private static function positive(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }
}
