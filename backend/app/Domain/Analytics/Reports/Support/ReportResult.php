<?php

namespace App\Domain\Analytics\Reports\Support;

use App\Domain\Analytics\Reports\ReportFilter;

/**
 * A built report: its columns, rows and totals row, ready for the page, the
 * exports and the automated e-mails. Money is integer minor units in
 * `currency`; every other number is already rounded.
 *
 * `chart` names the label column and the value column the page draws as
 * bars (null: no chart).
 */
final readonly class ReportResult
{
    /**
     * @param  list<Column>  $columns
     * @param  list<array<string, int|float|string|null>>  $rows
     * @param  array<string, int|float|string|null>|null  $totals
     * @param  array{label: string, value: string}|null  $chart
     */
    public function __construct(
        public string $key,
        public ReportFilter $filter,
        public array $columns,
        public array $rows,
        public ?array $totals,
        public string $currency,
        public ?array $chart = null,
    ) {}

    public function title(?string $locale = null): string
    {
        return __('reports.reports.'.$this->key.'.title', [], $locale);
    }

    public function description(?string $locale = null): string
    {
        return __('reports.reports.'.$this->key.'.description', [], $locale);
    }

    public function hasMoney(): bool
    {
        foreach ($this->columns as $column) {
            if ($column->type === ColumnType::Money) {
                return true;
            }
        }

        return false;
    }

    /**
     * One column of every row, in row order.
     *
     * @return list<int|float|string|null>
     */
    public function pluck(string $key): array
    {
        return array_map(fn (array $row) => $row[$key] ?? null, $this->rows);
    }
}
