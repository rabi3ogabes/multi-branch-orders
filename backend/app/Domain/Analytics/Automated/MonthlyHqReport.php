<?php

namespace App\Domain\Analytics\Automated;

use App\Domain\Analytics\Reports\CampaignRoi;
use App\Domain\Analytics\Reports\CustomerCohorts;
use App\Domain\Analytics\Reports\Kpis;
use App\Domain\Analytics\Reports\KpiSummary;
use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Analytics\Reports\Sales\SalesByBrand;
use App\Domain\Branches\Models\Company;

/**
 * The company's month for HQ: last calendar month (company-local dates)
 * against the month before — revenue and orders, a per-brand table, the
 * Part 5 KPIs with targets, the cohort headline (repeat within 30 days,
 * cross-brand customers) and the campaign ROI headline. The spreadsheet
 * holds the summary, KPIs, sales by brand, cohorts and campaign ROI.
 */
final class MonthlyHqReport
{
    public function __construct(
        private readonly Kpis $kpis,
        private readonly KpiSummary $kpiSummary,
        private readonly SalesByBrand $brands,
        private readonly CustomerCohorts $cohorts,
        private readonly CampaignRoi $campaigns,
    ) {}

    /** @param string $month Y-m */
    public function filter(Company $company, string $month): ReportFilter
    {
        $filter = ReportFilter::forCompany($company->id, $month.'-01', $month.'-01');
        $start = $filter->start($filter->timezone);

        return $filter->withRange($start->toDateString(), $start->endOfMonth()->toDateString());
    }

    public function compose(Company $company, string $month, string $locale): Digest
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $filter = $this->filter($company, $month);
            $start = $filter->start($filter->timezone);
            $before = $filter->withRange($start->subMonthNoOverflow()->toDateString(), $start->subDay()->toDateString());
            $now = $this->kpis->measure($filter);
            $then = $this->kpis->measure($before, customers: false, marketing: false);
            $kpiSheet = $this->kpiSummary->fromMeasures($filter, $now);
            $brands = $this->brands->build($filter);
            $roi = $this->campaigns->build($filter);
            $none = __('reports.automated.none', [], $locale);

            $met = count(array_filter($kpiSheet->rows, fn (array $row) => ($row['state'] ?? null) === 'met'));
            $measured = count(array_filter($kpiSheet->rows, fn (array $row) => ($row['state'] ?? null) !== 'no_data'));
            $roiTotals = $roi->totals ?? [];

            $replace = [
                'company' => $company->name,
                'month' => $month,
                'orders' => number_format($now['orders']),
                'revenue' => Format::money($now['revenue'], $filter->currency),
                'change' => Format::change($now['revenue'], $then['revenue'], $locale),
            ];
            $lines = [
                __('reports.automated.lines.revenue', ['value' => $replace['revenue'], 'change' => $replace['change']], $locale),
                __('reports.automated.lines.orders', ['value' => number_format($now['delivered']), 'placed' => $replace['orders'], 'change' => Format::change($now['orders'], $then['orders'], $locale)], $locale),
                __('reports.automated.lines.brands', ['value' => $brands->rows === [] ? $none : implode(' · ', array_map(
                    fn (array $row) => $row['brand'].' '.Format::money((int) $row['revenue'], $filter->currency), $brands->rows))], $locale),
                __('reports.automated.lines.kpis', ['met' => $met, 'total' => $measured], $locale),
                __('reports.automated.lines.repeat', ['value' => Format::percent($now['repeat'], $locale)], $locale),
                __('reports.automated.lines.cross_brand', ['value' => number_format($now['cross_brand']), 'previous' => number_format($now['cross_brand_previous'])], $locale),
                __('reports.automated.lines.campaigns', [
                    'orders' => number_format((int) ($roiTotals['orders'] ?? 0)),
                    'revenue' => Format::money((int) ($roiTotals['revenue'] ?? 0), $filter->currency),
                    'cost' => Format::money((int) ($roiTotals['cost'] ?? 0), $filter->currency),
                    'roi' => isset($roiTotals['roi']) ? Format::percent((float) $roiTotals['roi'], $locale) : $none,
                ], $locale),
            ];

            return new Digest(
                title: __('reports.automated.monthly_title', $replace, $locale),
                body: __('reports.automated.monthly_body', $replace, $locale),
                lines: $lines,
                sheets: [
                    SummarySheet::make($filter, $now, $then, $locale),
                    $kpiSheet,
                    $brands,
                    $this->cohorts->build($filter),
                    $roi,
                ],
                figures: [
                    'from' => $filter->from, 'to' => $filter->to, 'orders' => $now['orders'], 'delivered' => $now['delivered'],
                    'revenue' => $now['revenue'], 'previous_revenue' => $then['revenue'], 'kpis_met' => $met, 'kpis_measured' => $measured,
                    'repeat' => $now['repeat'], 'cross_brand' => $now['cross_brand'], 'cross_brand_previous' => $now['cross_brand_previous'],
                    'campaign_revenue' => (int) ($roiTotals['revenue'] ?? 0), 'campaign_cost' => (int) ($roiTotals['cost'] ?? 0),
                    'brands' => array_map(fn (array $row) => ['brand' => $row['brand'], 'orders' => $row['orders'], 'revenue' => $row['revenue']], $brands->rows),
                    'currency' => $filter->currency,
                ],
                url: Format::reportsUrl(['report' => 'kpis', 'from' => $filter->from, 'to' => $filter->to]),
                fileName: 'monthly-report_'.$company->slug.'_'.$month.'.xlsx',
            );
        } finally {
            app()->setLocale($previous);
        }
    }
}
