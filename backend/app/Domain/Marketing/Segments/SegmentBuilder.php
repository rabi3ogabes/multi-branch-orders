<?php

namespace App\Domain\Marketing\Segments;

use App\Domain\Branches\Models\Company;
use App\Domain\Marketing\Models\CustomerStat;
use App\Domain\Orders\Enums\OrderStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The nightly segmentation run (marketing:segments). For each company, from
 * its delivered orders: recency, 90-day frequency and spend, RFM quintile
 * scores, the lifecycle segment, which brands they order from (brand-only or
 * cross-brand), their favourite brand and menu category, and their home
 * branch (the delivery area they order from most). Rebuilt whole each run:
 * customers with no delivered order any more drop out.
 */
final class SegmentBuilder
{
    private const UPSERT_CHUNK = 500;

    /** @return int customers profiled */
    public function run(?CarbonImmutable $now = null): int
    {
        $now = ($now ?? CarbonImmutable::now())->startOfSecond();
        $profiled = 0;

        Company::query()->orderBy('id')->pluck('id')->each(function (int $companyId) use ($now, &$profiled): void {
            $profiled += $this->company($companyId, $now);
        });

        return $profiled;
    }

    /** @return int customers profiled for this company */
    public function company(int $companyId, CarbonImmutable $now): int
    {
        $rules = Rfm::rules();
        $since = $now->subDays($rules['window_days'])->toDateTimeString();

        $totals = $this->delivered($companyId)
            ->groupBy('customer_id')
            ->selectRaw(
                'customer_id, count(*) as orders_total, min(created_at) as first_at, max(created_at) as last_at, '
                .'sum(case when created_at >= ? then 1 else 0 end) as frequency, '
                .'sum(case when created_at >= ? then total else 0 end) as monetary',
                [$since, $since],
            )
            ->get();

        if ($totals->isEmpty()) {
            CustomerStat::query()->where('company_id', $companyId)->delete();

            return 0;
        }

        $brands = $this->counts($this->delivered($companyId), 'brand_id');
        $branches = $this->counts($this->delivered($companyId), 'branch_id');
        $categories = $this->counts(
            DB::table('order_items')
                ->join('orders', 'orders.id', '=', 'order_items.order_id')
                ->join('products', 'products.id', '=', 'order_items.product_id')
                ->where('orders.company_id', $companyId)
                ->where('orders.status', OrderStatus::Delivered->value),
            'products.category_id',
            'orders.customer_id',
            'sum(order_items.quantity)',
        );

        $profiles = [];
        foreach ($totals as $row) {
            $customerId = (int) $row->customer_id;
            $last = CarbonImmutable::parse((string) $row->last_at);
            $first = CarbonImmutable::parse((string) $row->first_at);
            $profiles[$customerId] = [
                'orders_total' => (int) $row->orders_total,
                'first' => $first,
                'last' => $last,
                'recency' => max(0, (int) floor($last->diffInDays($now, true))),
                'since_first' => max(0, (int) floor($first->diffInDays($now, true))),
                'frequency' => (int) $row->frequency,
                'monetary' => (int) $row->monetary,
            ];
        }

        $r = Rfm::quintiles(array_map(fn (array $p) => $p['recency'], $profiles), higherIsBetter: false);
        $f = Rfm::quintiles(array_map(fn (array $p) => $p['frequency'], $profiles));
        $m = Rfm::quintiles(array_map(fn (array $p) => $p['monetary'], $profiles));

        $rows = [];
        foreach ($profiles as $customerId => $p) {
            $byBrand = $brands[$customerId] ?? [];
            $brandIds = array_map('intval', array_keys($byBrand));
            sort($brandIds);

            $rows[] = [
                'customer_id' => $customerId,
                'company_id' => $companyId,
                'orders_total' => $p['orders_total'],
                'first_order_at' => $p['first']->toDateTimeString(),
                'last_order_at' => $p['last']->toDateTimeString(),
                'recency_days' => $p['recency'],
                'frequency_90d' => $p['frequency'],
                'monetary_90d_minor' => $p['monetary'],
                'r_score' => $r[$customerId],
                'f_score' => $f[$customerId],
                'm_score' => $m[$customerId],
                'rfm_segment' => Rfm::segment($p['orders_total'], $p['since_first'], $p['recency'], $r[$customerId], $f[$customerId], $m[$customerId], $rules)->value,
                'brand_ids' => json_encode($brandIds),
                'brand_count' => count($brandIds),
                'orders_by_brand' => json_encode((object) array_map('intval', $byBrand)),
                'favorite_brand_id' => self::top($byBrand),
                'favorite_category_id' => self::top($categories[$customerId] ?? []),
                'home_branch_id' => self::top($branches[$customerId] ?? []),
                'computed_at' => $now->toDateTimeString(),
                'created_at' => $now->toDateTimeString(),
                'updated_at' => $now->toDateTimeString(),
            ];
        }

        foreach (array_chunk($rows, self::UPSERT_CHUNK) as $chunk) {
            CustomerStat::query()->upsert($chunk, ['customer_id', 'company_id'], array_values(array_diff(array_keys($chunk[0]), ['customer_id', 'company_id', 'created_at'])));
        }

        // Anyone not refreshed by this run has no delivered order here any more.
        CustomerStat::query()->where('company_id', $companyId)->where('computed_at', '<', $now)->delete();

        return count($rows);
    }

    private function delivered(int $companyId): Builder
    {
        return DB::table('orders')
            ->where('company_id', $companyId)
            ->where('status', OrderStatus::Delivered->value);
    }

    /**
     * Orders (or units) per customer and key.
     *
     * @param  literal-string  $column
     * @param  literal-string  $customerColumn
     * @param  literal-string  $aggregate
     * @return array<int, array<int, int>> customer_id => [key => count]
     */
    private function counts(Builder $query, string $column, string $customerColumn = 'customer_id', string $aggregate = 'count(*)'): array
    {
        $rows = $query
            ->whereNotNull($column)
            ->groupBy($customerColumn, $column)
            ->selectRaw("{$customerColumn} as customer_id, {$column} as k, {$aggregate} as n")
            ->get();

        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row->customer_id][(int) $row->k] = (int) $row->n;
        }

        return $counts;
    }

    /**
     * The key with the highest count; the lowest id wins a tie.
     *
     * @param  array<int, int>  $counts
     */
    private static function top(array $counts): ?int
    {
        if ($counts === []) {
            return null;
        }

        ksort($counts);
        $best = null;
        foreach ($counts as $key => $count) {
            if ($best === null || $count > $counts[$best]) {
                $best = $key;
            }
        }

        return $best;
    }
}
