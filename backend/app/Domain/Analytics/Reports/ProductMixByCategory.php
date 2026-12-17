<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Analytics\Reports\Support\Column;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Analytics\Reports\Support\ReportResult;
use App\Domain\Analytics\Reports\Support\Stats;

/**
 * The product mix rolled up by menu category: the same delivered-order item
 * lines as ProductMix (see there), summed per category: products sold,
 * units, item revenue and its share of all item revenue.
 */
final class ProductMixByCategory implements Report
{
    public function __construct(private readonly ProductMix $mix) {}

    public function key(): string
    {
        return 'product_categories';
    }

    public function build(ReportFilter $filter): ReportResult
    {
        $groups = [];
        foreach ($this->mix->lines($filter) as $line) {
            $key = $line['category_id'] ?? 0;
            $groups[$key] ??= ['category' => $line['category'], 'products' => 0, 'quantity' => 0, 'revenue' => 0];
            $groups[$key]['products']++;
            $groups[$key]['quantity'] += $line['quantity'];
            $groups[$key]['revenue'] += $line['revenue'];
        }

        $revenue = (int) array_sum(array_column($groups, 'revenue'));
        $quantity = (int) array_sum(array_column($groups, 'quantity'));
        $rows = [];
        foreach ($groups as $group) {
            $rows[] = [...$group, 'share' => Stats::pct($group['revenue'], $revenue)];
        }
        usort($rows, fn (array $a, array $b) => [$b['revenue'], $a['category']] <=> [$a['revenue'], $b['category']]);

        return new ReportResult(
            key: $this->key(),
            filter: $filter,
            columns: [Column::text('category'), Column::int('products'), Column::int('quantity'), Column::money('revenue'), Column::percent('share')],
            rows: $rows,
            totals: [
                'category' => Names::total(), 'products' => (int) array_sum(array_column($rows, 'products')),
                'quantity' => $quantity, 'revenue' => $revenue, 'share' => $revenue > 0 ? 100.0 : null,
            ],
            currency: $filter->currency,
            chart: ['label' => 'category', 'value' => 'revenue'],
        );
    }
}
