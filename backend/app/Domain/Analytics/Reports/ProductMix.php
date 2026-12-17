<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Analytics\Reports\Support\Column;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Analytics\Reports\Support\OrderSource;
use App\Domain\Analytics\Reports\Support\ReportResult;
use App\Domain\Analytics\Reports\Support\Stats;
use App\Domain\Orders\Enums\OrderStatus;
use Illuminate\Support\Facades\DB;

/**
 * What sells: every item line of the DELIVERED orders placed in range
 * (cancelled and refunded orders are left out), grouped by product.
 *
 * - quantity: units sold; orders: distinct orders containing it;
 * - revenue: sum of the lines' `line_total` (unit price plus options, times
 *   quantity) — item revenue before order-level discounts and delivery fees,
 *   so the total equals the sum of the delivered orders' `subtotal`;
 * - share: the product's revenue as a percent of all item revenue;
 * - avg price: revenue ÷ quantity.
 *
 * A product deleted since keeps its line names and shows as uncategorised.
 * Sorted by revenue, highest first.
 */
final class ProductMix implements Report
{
    public function __construct(private readonly OrderSource $source) {}

    public function key(): string
    {
        return 'product_mix';
    }

    public function build(ReportFilter $filter): ReportResult
    {
        $lines = $this->lines($filter);
        $revenue = (int) array_sum(array_column($lines, 'revenue'));
        $quantity = (int) array_sum(array_column($lines, 'quantity'));

        $rows = array_map(fn (array $line) => [
            'product' => $line['product'],
            'category' => $line['category'],
            'brand' => $line['brand'],
            'quantity' => $line['quantity'],
            'orders' => $line['orders'],
            'revenue' => $line['revenue'],
            'avg_price' => Stats::perUnit($line['revenue'], $line['quantity']),
            'share' => Stats::pct($line['revenue'], $revenue),
        ], $lines);

        return new ReportResult(
            key: $this->key(),
            filter: $filter,
            columns: [
                Column::text('product'), Column::text('category'), Column::text('brand'),
                Column::int('quantity'), Column::int('orders'), Column::money('revenue'),
                Column::money('avg_price'), Column::percent('share'),
            ],
            rows: $rows,
            totals: [
                'product' => Names::total(), 'category' => null, 'brand' => null,
                'quantity' => $quantity, 'orders' => null, 'revenue' => $revenue,
                'avg_price' => Stats::perUnit($revenue, $quantity), 'share' => $revenue > 0 ? 100.0 : null,
            ],
            currency: $filter->currency,
            chart: ['label' => 'product', 'value' => 'revenue'],
        );
    }

    /**
     * One entry per product, highest revenue first.
     *
     * @return list<array{product: string, category: string, category_id: int|null, brand: string, quantity: int, orders: int, revenue: int}>
     */
    public function lines(ReportFilter $filter): array
    {
        $delivered = $this->source->query($filter)->where('orders.status', OrderStatus::Delivered->value)->select('orders.id')->toBase();
        $arabic = app()->getLocale() === 'ar';

        /** @var array<string, array{product_id: int|null, name: string, quantity: int, revenue: int, orders: array<int, true>}> $groups */
        $groups = [];
        DB::table('order_items')
            ->whereIn('order_id', $delivered)
            ->select(['id', 'order_id', 'product_id', 'name_en', 'name_ar', 'quantity', 'line_total'])
            ->lazyById(1000, 'id')
            ->each(function (object $line) use (&$groups, $arabic) {
                $productId = $line->product_id === null ? null : (int) $line->product_id;
                $key = $productId !== null ? 'p'.$productId : 'n'.$line->name_en;
                $groups[$key] ??= [
                    'product_id' => $productId,
                    'name' => (string) ($arabic && $line->name_ar !== '' ? $line->name_ar : $line->name_en),
                    'quantity' => 0, 'revenue' => 0, 'orders' => [],
                ];
                $groups[$key]['quantity'] += (int) $line->quantity;
                $groups[$key]['revenue'] += (int) $line->line_total;
                $groups[$key]['orders'][(int) $line->order_id] = true;
            });

        $productIds = array_values(array_filter(array_column($groups, 'product_id'), fn (?int $id) => $id !== null));
        $productCategories = $productIds === [] ? [] : array_map('intval', DB::table('products')->whereIn('id', $productIds)->pluck('category_id', 'id')->all());
        $productBrands = $productIds === [] ? [] : array_map('intval', DB::table('products')->whereIn('id', $productIds)->pluck('brand_id', 'id')->all());
        $categories = Names::categories(array_values(array_unique($productCategories)));
        $brands = Names::brands(array_values(array_unique($productBrands)));

        $lines = [];
        foreach ($groups as $group) {
            $categoryId = $group['product_id'] === null ? null : ($productCategories[$group['product_id']] ?? null);
            $brandId = $group['product_id'] === null ? null : ($productBrands[$group['product_id']] ?? null);
            $lines[] = [
                'product' => $group['name'],
                'category' => $categoryId !== null ? ($categories[$categoryId] ?? __('reports.uncategorised')) : __('reports.uncategorised'),
                'category_id' => $categoryId,
                'brand' => $brandId === null ? '' : ($brands[$brandId] ?? ''),
                'quantity' => $group['quantity'],
                'orders' => count($group['orders']),
                'revenue' => $group['revenue'],
            ];
        }

        usort($lines, fn (array $a, array $b) => [$b['revenue'], $b['quantity'], $a['product']] <=> [$a['revenue'], $a['quantity'], $b['product']]);

        return $lines;
    }
}
