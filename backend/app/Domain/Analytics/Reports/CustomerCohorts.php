<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Analytics\Reports\Support\Column;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Analytics\Reports\Support\ReportResult;
use App\Domain\Analytics\Reports\Support\ReportSettings;
use App\Domain\Analytics\Reports\Support\Stats;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;

/**
 * Customer cohorts, retention and cross-brand growth, one row per calendar
 * month (company timezone) from the month of `from` to the month of `to`.
 *
 * Reads every DELIVERED order of the branches in scope placed before now
 * (not only those in range: a first order and later returns can fall
 * outside it). Channel and order-type filters do not apply here.
 *
 * - cohort: a customer belongs to the month of their first delivered order
 *   in scope; new customers = cohort size;
 * - repeat: share of the cohort with another delivered order within
 *   reports.repeat_window_days (default 30) of the first (KPI ≥ 40%);
 * - M1…Mn: share of the cohort with a delivered order n months after their
 *   first month (empty while that month has not come yet); n =
 *   reports.cohort_months (default 6);
 * - active: customers with a delivered order in the month;
 * - cross-brand: active customers who have, by the end of that month,
 *   ordered from two or more brands (KPI: growing month over month); share
 *   of active.
 *
 * Totals: cohort sizes summed; repeat and Mn pooled over every cohort that
 * can show them.
 */
final class CustomerCohorts implements Report
{
    public function __construct(private readonly ReportSettings $settings) {}

    public function key(): string
    {
        return 'cohorts';
    }

    public function build(ReportFilter $filter): ReportResult
    {
        return $this->compute($filter)['result'];
    }

    /**
     * The headline numbers for KPIs: customers whose first order fell in the
     * range, how many came back within the repeat window, and cross-brand
     * customers in the range's last month and the month before it.
     *
     * @return array{new_customers: int, repeat_customers: int, repeat: float|null, cross_brand: int, cross_brand_previous: int, active: int}
     */
    public function summary(ReportFilter $filter): array
    {
        $start = $filter->start($filter->timezone);
        $extended = $filter->withRange($start->startOfMonth()->subMonth()->toDateString(), $filter->to);
        $raw = $this->compute($extended)['raw'];
        $fromIdx = self::index($start);
        $toIdx = self::index($filter->end($filter->timezone)->subDay());

        $new = 0;
        $repeat = 0;
        foreach ($raw as $m => $counts) {
            if ($m >= $fromIdx && $m <= $toIdx) {
                $new += $counts['new'];
                $repeat += $counts['repeat'];
            }
        }

        return [
            'new_customers' => $new,
            'repeat_customers' => $repeat,
            'repeat' => Stats::pct($repeat, $new),
            'cross_brand' => $raw[$toIdx]['cross'] ?? 0,
            'cross_brand_previous' => $raw[$toIdx - 1]['cross'] ?? 0,
            'active' => $raw[$toIdx]['active'] ?? 0,
        ];
    }

    /**
     * @return array{result: ReportResult, raw: array<int, array{new: int, repeat: int, active: int, cross: int}>}
     */
    private function compute(ReportFilter $filter): array
    {
        $tz = $filter->timezone;
        $window = $this->settings->repeatWindowDays($filter->companyId) * 86400;
        $months = $this->settings->cohortMonths($filter->companyId);
        $now = CarbonImmutable::now($tz);
        $current = self::index($now);
        $fromIdx = self::index($filter->start($tz));
        $toIdx = self::index($filter->end($tz)->subDay());

        /** @var array<int, array{first: int, stamps: list<int>, months: array<int, true>, brands: array<int, int>}> $customers */
        $customers = [];
        if ($filter->branchIds !== []) {
            Order::withoutGlobalScopes()
                ->whereIn('branch_id', $filter->branchIds)
                ->where('status', OrderStatus::Delivered->value)
                ->where('created_at', '<', $now->utc())
                ->select(['id', 'customer_id', 'brand_id', 'created_at'])
                ->lazyById(2000, 'id')
                ->each(function (Order $order) use (&$customers, $tz) {
                    $stamp = $order->created_at->getTimestamp();
                    $month = self::index($order->created_at->setTimezone($tz));
                    $c = $customers[$order->customer_id] ?? ['first' => $stamp, 'stamps' => [], 'months' => [], 'brands' => []];
                    $c['first'] = min($c['first'], $stamp);
                    $c['stamps'][] = $stamp;
                    $c['months'][$month] = true;
                    $c['brands'][$order->brand_id] = min($c['brands'][$order->brand_id] ?? $month, $month);
                    $customers[$order->customer_id] = $c;
                });
        }

        $cohorts = [];
        foreach ($customers as $id => $c) {
            $cohorts[self::index(CarbonImmutable::createFromTimestamp($c['first'], $tz))][] = $id;
        }

        $rows = [];
        $raw = [];
        $pooled = ['new' => 0, 'repeat' => 0];
        $pooledBack = array_fill(1, $months, 0);
        $pooledSize = array_fill(1, $months, 0);
        for ($m = $fromIdx; $m <= $toIdx; $m++) {
            $members = $cohorts[$m] ?? [];
            $size = count($members);
            $repeat = 0;
            foreach ($members as $id) {
                $first = $customers[$id]['first'];
                foreach ($customers[$id]['stamps'] as $stamp) {
                    if ($stamp > $first && $stamp - $first <= $window) {
                        $repeat++;
                        break;
                    }
                }
            }

            $row = ['month' => self::label($m), 'new_customers' => $size, 'repeat' => Stats::pct($repeat, $size)];
            $pooled['new'] += $size;
            $pooled['repeat'] += $repeat;
            for ($k = 1; $k <= $months; $k++) {
                if ($m + $k > $current) {
                    $row['m'.$k] = null;

                    continue;
                }
                $back = count(array_filter($members, fn (int $id) => isset($customers[$id]['months'][$m + $k])));
                $row['m'.$k] = Stats::pct($back, $size);
                $pooledBack[$k] += $back;
                $pooledSize[$k] += $size;
            }

            $active = 0;
            $cross = 0;
            foreach ($customers as $c) {
                if (! isset($c['months'][$m])) {
                    continue;
                }
                $active++;
                if (count(array_filter($c['brands'], fn (int $since) => $since <= $m)) >= 2) {
                    $cross++;
                }
            }
            $row['active_customers'] = $active;
            $row['cross_brand_customers'] = $cross;
            $row['cross_brand_share'] = Stats::pct($cross, $active);
            $rows[] = $row;
            $raw[$m] = ['new' => $size, 'repeat' => $repeat, 'active' => $active, 'cross' => $cross];
        }

        $columns = [Column::text('month'), Column::int('new_customers'), Column::percent('repeat')];
        $totals = ['month' => Names::total(), 'new_customers' => $pooled['new'], 'repeat' => Stats::pct($pooled['repeat'], $pooled['new'])];
        for ($k = 1; $k <= $months; $k++) {
            $columns[] = Column::percent('m'.$k, __('reports.columns.month_n', ['n' => $k]));
            $totals['m'.$k] = Stats::pct($pooledBack[$k] ?? 0, $pooledSize[$k] ?? 0);
        }
        $columns[] = Column::int('active_customers');
        $columns[] = Column::int('cross_brand_customers');
        $columns[] = Column::percent('cross_brand_share');
        $totals += ['active_customers' => null, 'cross_brand_customers' => null, 'cross_brand_share' => null];

        return ['raw' => $raw, 'result' => new ReportResult(
            key: $this->key(),
            filter: $filter,
            columns: $columns,
            rows: $rows,
            totals: $totals,
            currency: $filter->currency,
            chart: ['label' => 'month', 'value' => 'new_customers'],
        )];
    }

    /** Months since year 0, for arithmetic on calendar months. */
    private static function index(CarbonImmutable $moment): int
    {
        return $moment->year * 12 + $moment->month - 1;
    }

    private static function label(int $index): string
    {
        return sprintf('%04d-%02d', intdiv($index, 12), $index % 12 + 1);
    }
}
