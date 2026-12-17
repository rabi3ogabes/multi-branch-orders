<?php

namespace App\Domain\Analytics\Automated;

use App\Domain\Analytics\Reports\CancellationReasons;
use App\Domain\Analytics\Reports\DeliveryTimes;
use App\Domain\Analytics\Reports\Kpis;
use App\Domain\Analytics\Reports\ProductMix;
use App\Domain\Analytics\Reports\ReportFilter;
use App\Domain\Analytics\Reports\Sales\SalesByBranch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;

/**
 * A brand's week for its managers: last Monday–Sunday (brand-local dates)
 * against the week before — revenue, orders, average order, on-time rate,
 * cancellations, rating and the top products (reports.weekly_top_products,
 * default 5). The spreadsheet holds the summary, sales by branch, the
 * product mix, cancellation reasons and the delivery time breakdown.
 * Figures follow the report definitions (Kpis, SalesReport, ProductMix …).
 */
final class WeeklyBrandReport
{
    public function __construct(
        private readonly Kpis $kpis,
        private readonly SalesByBranch $branches,
        private readonly ProductMix $products,
        private readonly CancellationReasons $cancellations,
        private readonly DeliveryTimes $delivery,
        private readonly SettingsService $settings,
    ) {}

    /** @param string $monday the week's Monday, Y-m-d */
    public function filter(Brand $brand, string $monday): ReportFilter
    {
        $filter = ReportFilter::forBrands($brand->company_id, [$brand->id], $monday, $monday);
        $start = $filter->start($filter->timezone);

        return $filter->withRange($monday, $start->addDays(6)->toDateString());
    }

    public function compose(Brand $brand, string $monday, string $locale): Digest
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            $filter = $this->filter($brand, $monday);
            $now = $this->kpis->measure($filter, customers: false, marketing: false);
            $before = $this->kpis->measure($filter->previous(), customers: false, marketing: false);
            $top = max(1, (int) $this->settings->get('reports.weekly_top_products', new SettingScope($brand->company_id, $brand->id), 5));
            $products = array_slice($this->products->lines($filter), 0, $top);

            $replace = [
                'brand' => $brand->localized('name', $locale),
                'date' => $monday,
                'orders' => number_format($now['orders']),
                'revenue' => Format::money($now['revenue'], $filter->currency),
                'change' => Format::change($now['revenue'], $before['revenue'], $locale),
            ];
            $none = __('reports.automated.none', [], $locale);
            $lines = [
                __('reports.automated.lines.revenue', ['value' => $replace['revenue'], 'change' => $replace['change']], $locale),
                __('reports.automated.lines.orders', ['value' => number_format($now['delivered']), 'placed' => $replace['orders'], 'change' => Format::change($now['orders'], $before['orders'], $locale)], $locale),
                __('reports.automated.lines.aov', ['value' => Format::money($now['aov'], $filter->currency)], $locale),
                __('reports.automated.lines.on_time', ['value' => Format::percent($now['on_time'], $locale)], $locale),
                __('reports.automated.lines.cancelled', ['value' => number_format($now['cancelled']), 'rate' => Format::percent($now['cancel_rate'], $locale)], $locale),
                __('reports.automated.lines.rating', ['value' => $now['rating'] === null ? $none : number_format($now['rating'], 2).' ★'], $locale),
                __('reports.automated.lines.top_products', ['value' => $products === [] ? $none
                    : implode(', ', array_map(fn (array $p) => $p['product'].' × '.$p['quantity'], $products))], $locale),
            ];

            return new Digest(
                title: __('reports.automated.weekly_title', $replace, $locale),
                body: __('reports.automated.weekly_body', $replace, $locale),
                lines: $lines,
                sheets: [
                    SummarySheet::make($filter, $now, $before, $locale),
                    $this->branches->build($filter),
                    $this->products->build($filter),
                    $this->cancellations->build($filter),
                    $this->delivery->build($filter),
                ],
                figures: [
                    'from' => $filter->from, 'to' => $filter->to, 'orders' => $now['orders'], 'delivered' => $now['delivered'],
                    'revenue' => $now['revenue'], 'aov' => $now['aov'], 'on_time' => $now['on_time'], 'cancelled' => $now['cancelled'],
                    'rating' => $now['rating'], 'previous_revenue' => $before['revenue'], 'previous_orders' => $before['orders'],
                    'top_products' => array_map(fn (array $p) => ['product' => $p['product'], 'quantity' => $p['quantity'], 'revenue' => $p['revenue']], $products),
                    'currency' => $filter->currency,
                ],
                url: Format::reportsUrl(['report' => 'sales_branch', 'from' => $filter->from, 'to' => $filter->to, 'brand' => $brand->id]),
                fileName: 'weekly-report_'.$brand->slug.'_'.$filter->from.'.xlsx',
            );
        } finally {
            app()->setLocale($previous);
        }
    }
}
