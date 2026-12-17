<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Analytics\Reports\Sales\SalesByBranch;
use App\Domain\Analytics\Reports\Sales\SalesByBrand;
use App\Domain\Analytics\Reports\Sales\SalesByChannel;
use App\Domain\Analytics\Reports\Sales\SalesByHour;
use App\Domain\Analytics\Reports\Sales\SalesByType;
use App\Domain\Analytics\Reports\Sales\SalesByWeekday;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/** Every report, by key and by group, in the order the page lists them. */
final class ReportCatalog
{
    /** @var array<string, array<string, class-string<Report>>> */
    public const GROUPS = [
        'sales' => [
            'sales_brand' => SalesByBrand::class,
            'sales_branch' => SalesByBranch::class,
            'sales_hour' => SalesByHour::class,
            'sales_weekday' => SalesByWeekday::class,
            'sales_channel' => SalesByChannel::class,
            'sales_type' => SalesByType::class,
        ],
        'menu' => [
            'product_mix' => ProductMix::class,
            'product_categories' => ProductMixByCategory::class,
        ],
        'operations' => [
            'prep_accuracy' => PrepTimeAccuracy::class,
            'delivery_times' => DeliveryTimes::class,
            'driver_performance' => DriverPerformance::class,
            'cancellations' => CancellationReasons::class,
        ],
        'growth' => [
            'kpis' => KpiSummary::class,
            'cohorts' => CustomerCohorts::class,
            'campaign_roi' => CampaignRoi::class,
        ],
    ];

    public const DEFAULT = 'sales_branch';

    public function __construct(private readonly Container $container) {}

    /** @return list<string> */
    public static function keys(): array
    {
        $keys = [];
        foreach (self::GROUPS as $reports) {
            $keys = [...$keys, ...array_keys($reports)];
        }

        return $keys;
    }

    public static function has(string $key): bool
    {
        return in_array($key, self::keys(), true);
    }

    public function make(string $key): Report
    {
        foreach (self::GROUPS as $reports) {
            if (isset($reports[$key])) {
                return $this->container->make($reports[$key]);
            }
        }

        throw new InvalidArgumentException("Unknown report [{$key}].");
    }

    public function build(string $key, ReportFilter $filter): Support\ReportResult
    {
        return $this->make($key)->build($filter);
    }
}
