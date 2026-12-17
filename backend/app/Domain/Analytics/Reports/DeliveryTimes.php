<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Analytics\Reports\Support\Column;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Analytics\Reports\Support\OrderSource;
use App\Domain\Analytics\Reports\Support\ReportResult;
use App\Domain\Analytics\Reports\Support\ReportSettings;
use App\Domain\Analytics\Reports\Support\Stats;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Where delivery time goes, per branch. Counts DELIVERED DELIVERY orders
 * placed in range (pickup orders and anything not delivered are left out).
 * Each step is in minutes, averaged and at the 90th percentile; an order
 * missing either timestamp of a step is left out of that step only.
 *
 * - to accept: placed (`pending_since`, else `created_at`) → `accepted_at`;
 * - prep: `accepted_at` → `ready_actual_at`;
 * - to pickup: `ready_actual_at` → the trip's `picked_up_at`;
 * - ride: the trip's `picked_up_at` → `delivered_at`;
 * - total: `created_at` → `delivered_at`;
 * - driver wait (KPI < 3 min): the trip's `arrived_branch_at` →
 *   `picked_up_at`, the driver's time at the branch;
 * - food wait (KPI < 4 min): `ready_actual_at` → the trip's
 *   `arrived_branch_at`, 0 when the driver was there first: the food
 *   waiting for a driver;
 * - on time (KPI ≥ 90%): `delivered_at` ≤ `promised_at` +
 *   reports.on_time_grace_minutes (default 0), of orders with a promise.
 */
final class DeliveryTimes implements Report
{
    public const STEPS = ['to_accept', 'prep', 'to_pickup', 'ride', 'total'];

    public function __construct(
        private readonly OrderSource $source,
        private readonly ReportSettings $settings,
    ) {}

    public function key(): string
    {
        return 'delivery_times';
    }

    public function build(ReportFilter $filter): ReportResult
    {
        $samples = $this->samples($filter);
        $rows = [];
        foreach (Names::branches($filter->branchIds) as $branchId => $name) {
            $rows[] = ['branch' => $name, ...self::measure($samples[$branchId] ?? self::emptySamples())];
        }

        $columns = [Column::text('branch'), Column::int('orders')];
        foreach (self::STEPS as $step) {
            $columns[] = Column::minutes($step.'_avg');
            $columns[] = Column::minutes($step.'_p90');
        }
        $columns[] = Column::minutes('driver_wait_avg');
        $columns[] = Column::minutes('food_wait_avg');
        $columns[] = Column::percent('on_time');

        return new ReportResult(
            key: $this->key(),
            filter: $filter,
            columns: $columns,
            rows: $rows,
            totals: ['branch' => Names::total(), ...self::measure(self::merge($samples))],
            currency: $filter->currency,
            chart: ['label' => 'branch', 'value' => 'total_avg'],
        );
    }

    /**
     * Raw step durations per branch.
     *
     * @return array<int, array{orders: int, steps: array<string, list<float>>, driver_wait: list<float>, food_wait: list<float>, promised: int, on_time: int}>
     */
    public function samples(ReportFilter $filter): array
    {
        $grace = $this->settings->onTimeGrace($filter->companyId);
        $samples = [];

        $this->source->query($filter)
            ->where('orders.type', OrderType::Delivery->value)
            ->where('orders.status', OrderStatus::Delivered->value)
            ->select(['id', 'branch_id', 'trip_id', 'created_at', 'pending_since', 'accepted_at', 'ready_actual_at', 'promised_at', 'delivered_at'])
            ->chunkById(500, function (Collection $orders) use (&$samples, $grace) {
                $tripIds = $orders->pluck('trip_id')->filter()->unique()->values()->all();
                $arrivals = $tripIds === [] ? collect() : DB::table('trips')->whereIn('id', $tripIds)->pluck('arrived_branch_at', 'id');
                $pickups = $tripIds === [] ? collect() : DB::table('trips')->whereIn('id', $tripIds)->pluck('picked_up_at', 'id');

                /** @var Order $order */
                foreach ($orders as $order) {
                    $arrivedAt = $order->trip_id === null ? null : $arrivals->get($order->trip_id);
                    $pickedUpAt = $order->trip_id === null ? null : $pickups->get($order->trip_id);
                    $arrived = is_string($arrivedAt) ? CarbonImmutable::parse($arrivedAt, 'UTC') : null;
                    $pickedUp = is_string($pickedUpAt) ? CarbonImmutable::parse($pickedUpAt, 'UTC') : null;

                    $s = $samples[$order->branch_id] ?? self::emptySamples();
                    $s['orders']++;
                    $steps = [
                        'to_accept' => Stats::minutes($order->pending_since ?? $order->created_at, $order->accepted_at),
                        'prep' => Stats::minutes($order->accepted_at, $order->ready_actual_at),
                        'to_pickup' => Stats::minutes($order->ready_actual_at, $pickedUp),
                        'ride' => Stats::minutes($pickedUp, $order->delivered_at),
                        'total' => Stats::minutes($order->created_at, $order->delivered_at),
                    ];
                    foreach ($steps as $step => $minutes) {
                        if ($minutes !== null) {
                            $s['steps'][$step][] = $minutes;
                        }
                    }

                    $driverWait = Stats::minutes($arrived, $pickedUp);
                    if ($driverWait !== null) {
                        $s['driver_wait'][] = $driverWait;
                    }
                    if ($order->ready_actual_at !== null && $arrived !== null) {
                        $s['food_wait'][] = Stats::minutes($order->ready_actual_at, $arrived) ?? 0.0;
                    }
                    if ($order->promised_at !== null && $order->delivered_at !== null) {
                        $s['promised']++;
                        if ($order->delivered_at->lessThanOrEqualTo($order->promised_at->addMinutes($grace))) {
                            $s['on_time']++;
                        }
                    }

                    $samples[$order->branch_id] = $s;
                }
            }, 'orders.id', 'id');

        return $samples;
    }

    /**
     * @param  array{orders: int, steps: array<string, list<float>>, driver_wait: list<float>, food_wait: list<float>, promised: int, on_time: int}  $s
     * @return array<string, int|float|null>
     */
    public static function measure(array $s): array
    {
        $row = ['orders' => $s['orders']];
        foreach (self::STEPS as $step) {
            $row[$step.'_avg'] = Stats::avg($s['steps'][$step] ?? []);
            $row[$step.'_p90'] = Stats::p90($s['steps'][$step] ?? []);
        }
        $row['driver_wait_avg'] = Stats::avg($s['driver_wait']);
        $row['food_wait_avg'] = Stats::avg($s['food_wait']);
        $row['on_time'] = Stats::pct($s['on_time'], $s['promised']);

        return $row;
    }

    /**
     * All branches' samples together.
     *
     * @param  array<int, array{orders: int, steps: array<string, list<float>>, driver_wait: list<float>, food_wait: list<float>, promised: int, on_time: int}>  $samples
     * @return array{orders: int, steps: array<string, list<float>>, driver_wait: list<float>, food_wait: list<float>, promised: int, on_time: int}
     */
    public static function merge(array $samples): array
    {
        $all = self::emptySamples();
        foreach ($samples as $s) {
            $all['orders'] += $s['orders'];
            foreach ($s['steps'] as $step => $values) {
                $all['steps'][$step] = [...($all['steps'][$step] ?? []), ...$values];
            }
            $all['driver_wait'] = [...$all['driver_wait'], ...$s['driver_wait']];
            $all['food_wait'] = [...$all['food_wait'], ...$s['food_wait']];
            $all['promised'] += $s['promised'];
            $all['on_time'] += $s['on_time'];
        }

        return $all;
    }

    /**
     * @return array{orders: int, steps: array<string, list<float>>, driver_wait: list<float>, food_wait: list<float>, promised: int, on_time: int}
     */
    private static function emptySamples(): array
    {
        return ['orders' => 0, 'steps' => [], 'driver_wait' => [], 'food_wait' => [], 'promised' => 0, 'on_time' => 0];
    }
}
