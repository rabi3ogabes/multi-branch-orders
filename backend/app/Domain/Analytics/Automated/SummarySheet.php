<?php

namespace App\Domain\Analytics\Automated;

use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Analytics\Reports\Support\Column;
use App\Domain\Analytics\Reports\Support\ReportResult;

/**
 * The "this period vs previous" sheet of an automated report. Figures are
 * written as text in the recipient's language (money with its currency),
 * the change as a number.
 */
final class SummarySheet
{
    /**
     * @param  array<string, int|float|null>  $now  Kpis::measure
     * @param  array<string, int|float|null>  $before  Kpis::measure of the previous period
     */
    public static function make(ReportFilter $filter, array $now, array $before, string $locale): ReportResult
    {
        $money = fn (int|float|null $v) => $v === null ? '' : Format::money((int) $v, $filter->currency);
        $int = fn (int|float|null $v) => $v === null ? '' : number_format((int) $v);
        $pct = fn (int|float|null $v) => $v === null ? '' : Format::percent((float) $v, $locale);
        $stars = fn (int|float|null $v) => $v === null ? '' : number_format((float) $v, 2).' ★';

        $rows = [];
        foreach ([
            'revenue' => $money, 'orders' => $int, 'delivered' => $int, 'aov' => $money,
            'on_time' => $pct, 'cancelled' => $int, 'rating' => $stars,
        ] as $metric => $format) {
            $rows[] = [
                'metric' => __('reports.automated.summary.'.$metric, [], $locale),
                'current' => $format($now[$metric] ?? null),
                'previous' => $format($before[$metric] ?? null),
                'change' => Format::changePercent($now[$metric] ?? null, $before[$metric] ?? null),
            ];
        }

        return new ReportResult(
            key: 'summary',
            filter: $filter,
            columns: [
                Column::text('metric', __('reports.automated.summary.metric', [], $locale)),
                Column::text('current', __('reports.automated.summary.current', [], $locale)),
                Column::text('previous', __('reports.automated.summary.previous', [], $locale)),
                Column::percent('change', __('reports.automated.summary.change', [], $locale)),
            ],
            rows: $rows,
            totals: null,
            currency: $filter->currency,
        );
    }
}
