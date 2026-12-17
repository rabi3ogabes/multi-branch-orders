<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Analytics\Reports\Support\Column;
use App\Domain\Analytics\Reports\Support\ReportResult;

/**
 * The success KPIs of the platform (MASTER_PROMPT Part 5) for the filter,
 * each with its target and whether it is met. Figures and their exact
 * definitions: Kpis. A KPI without data in range shows as empty and
 * "no data".
 *
 * Targets: auto accept ≥ 90%; placed → accepted < 60 s; driver waiting at
 * branch < 3 min; food waiting for driver < 4 min; on-time ≥ 90%; marketing
 * cost per order ≈ 0 (≤ 1% of AOV); repeat customers within 30 days ≥ 40%;
 * cross-brand customers growing month over month.
 */
final class KpiSummary implements Report
{
    public function __construct(private readonly Kpis $kpis) {}

    public function key(): string
    {
        return 'kpis';
    }

    public function build(ReportFilter $filter): ReportResult
    {
        return $this->fromMeasures($filter, $this->kpis->measure($filter));
    }

    /**
     * @param  array<string, int|float|null>  $k  Kpis::measure output
     */
    public function fromMeasures(ReportFilter $filter, array $k): ReportResult
    {
        $aov = (int) ($k['aov'] ?? 0);
        $costPerOrder = $k['marketing_cost_per_order'];
        $crossNow = (int) ($k['cross_brand'] ?? 0);
        $crossBefore = (int) ($k['cross_brand_previous'] ?? 0);

        $rows = [
            $this->row('auto_accept', $k['auto_accept'], '%', '≥ 90%', fn (float $v) => $v >= 90),
            $this->row('accept_seconds', $k['accept_seconds'], 's', '< 60 s', fn (float $v) => $v < 60),
            $this->row('driver_wait', $k['driver_wait'], 'min', '< 3 min', fn (float $v) => $v < 3),
            $this->row('food_wait', $k['food_wait'], 'min', '< 4 min', fn (float $v) => $v < 4),
            $this->row('on_time', $k['on_time'], '%', '≥ 90%', fn (float $v) => $v >= 90),
            $this->row('marketing_cost_per_order', $costPerOrder === null ? null : round(((int) $costPerOrder) / 100, 2), $filter->currency, '≈ 0',
                fn (float $v) => $aov <= 0 ? $v <= 0 : $v * 100 <= $aov * 0.01),
            $this->row('repeat', $k['repeat'], '%', '≥ 40%', fn (float $v) => $v >= 40),
            $this->row('cross_brand', $crossNow === 0 && $crossBefore === 0 ? null : (float) $crossNow, '', __('reports.kpi.growing', ['previous' => $crossBefore]),
                fn (float $v) => $v > $crossBefore),
        ];

        return new ReportResult(
            key: $this->key(),
            filter: $filter,
            columns: [Column::text('metric'), Column::decimal('value'), Column::text('unit'), Column::text('target'), Column::text('status')],
            rows: $rows,
            totals: null,
            currency: $filter->currency,
        );
    }

    /**
     * @param  callable(float): bool  $met
     * @return array<string, int|float|string|null>
     */
    private function row(string $metric, int|float|null $value, string $unit, string $target, callable $met): array
    {
        $status = $value === null ? 'no_data' : ($met((float) $value) ? 'met' : 'missed');

        return [
            'metric' => __('reports.kpi.metrics.'.$metric),
            'value' => $value === null ? null : (float) $value,
            'unit' => $unit,
            'target' => $target,
            'status' => __('reports.kpi.status.'.$status),
            'state' => $status,
        ];
    }
}
