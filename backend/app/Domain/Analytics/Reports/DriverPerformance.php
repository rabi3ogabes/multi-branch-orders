<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Analytics\Reports\Support\Column;
use App\Domain\Analytics\Reports\Support\Names;
use App\Domain\Analytics\Reports\Support\OrderSource;
use App\Domain\Analytics\Reports\Support\ReportResult;
use App\Domain\Analytics\Reports\Support\ReportSettings;
use App\Domain\Analytics\Reports\Support\Stats;
use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * How each driver did for the branches in scope.
 *
 * Deliveries: DELIVERED DELIVERY orders placed in range with a driver.
 * - on time: delivered ≤ promised + reports.on_time_grace_minutes, of those
 *   with a promise;
 * - avg delivery: the trip's `picked_up_at` → the order's `delivered_at`;
 * - rating: mean `delivery_stars` of those orders' ratings;
 * - cash collected: sum of `cash_collected` on those orders (minor units).
 *
 * Offers: offers made in range (driver_offers.created_at, per branch
 * timezone) on trips of the branches in scope. Acceptance rate = accepted ÷
 * (accepted + declined + expired); withdrawn and still-pending offers do not
 * count against the driver.
 *
 * Every driver with a delivery or an offer is listed, most deliveries first.
 */
final class DriverPerformance implements Report
{
    public function __construct(
        private readonly OrderSource $source,
        private readonly ReportSettings $settings,
    ) {}

    public function key(): string
    {
        return 'driver_performance';
    }

    public function build(ReportFilter $filter): ReportResult
    {
        $grace = $this->settings->onTimeGrace($filter->companyId);
        /** @var array<int, array{deliveries: int, promised: int, on_time: int, minutes: list<float>, stars: list<int>, cash: int, offers: int, accepted: int, answered: int}> $drivers keyed by users.id */
        $drivers = [];
        $blank = ['deliveries' => 0, 'promised' => 0, 'on_time' => 0, 'minutes' => [], 'stars' => [], 'cash' => 0, 'offers' => 0, 'accepted' => 0, 'answered' => 0];

        $this->source->query($filter)
            ->where('orders.type', OrderType::Delivery->value)
            ->where('orders.status', OrderStatus::Delivered->value)
            ->whereNotNull('orders.driver_id')
            ->select(['id', 'driver_id', 'trip_id', 'promised_at', 'delivered_at', 'cash_collected'])
            ->chunkById(500, function (Collection $orders) use (&$drivers, $blank, $grace) {
                $tripIds = $orders->pluck('trip_id')->filter()->unique()->values()->all();
                $pickups = $tripIds === [] ? collect() : DB::table('trips')->whereIn('id', $tripIds)->pluck('picked_up_at', 'id');
                $stars = DB::table('ratings')->whereIn('order_id', $orders->modelKeys())->whereNotNull('delivery_stars')->pluck('delivery_stars', 'order_id');

                /** @var Order $order */
                foreach ($orders as $order) {
                    $d = $drivers[(int) $order->driver_id] ?? $blank;
                    $d['deliveries']++;
                    $d['cash'] += (int) $order->cash_collected;
                    if ($order->promised_at !== null && $order->delivered_at !== null) {
                        $d['promised']++;
                        $d['on_time'] += $order->delivered_at->lessThanOrEqualTo($order->promised_at->addMinutes($grace)) ? 1 : 0;
                    }
                    $pickedUp = $order->trip_id !== null ? $pickups->get($order->trip_id) : null;
                    $minutes = Stats::minutes($pickedUp === null ? null : CarbonImmutable::parse((string) $pickedUp, 'UTC'), $order->delivered_at);
                    if ($minutes !== null) {
                        $d['minutes'][] = $minutes;
                    }
                    if ($stars->has($order->id)) {
                        $d['stars'][] = (int) $stars->get($order->id);
                    }
                    $drivers[(int) $order->driver_id] = $d;
                }
            }, 'orders.id', 'id');

        $offers = DB::table('driver_offers')
            ->join('trips', 'trips.id', '=', 'driver_offers.trip_id')
            ->join('drivers', 'drivers.id', '=', 'driver_offers.driver_id')
            ->where(fn (QueryBuilder $q) => $this->source->window($q, $filter, 'trips.branch_id', 'driver_offers.created_at'))
            ->groupBy('drivers.user_id', 'driver_offers.status')
            ->selectRaw('drivers.user_id as user_id, driver_offers.status as status, count(*) as n')
            ->get();
        foreach ($offers as $row) {
            $userId = (int) $row->user_id;
            $count = (int) $row->n;
            $d = $drivers[$userId] ?? $blank;
            $d['offers'] += $count;
            if ($row->status === OfferStatus::Accepted->value) {
                $d['accepted'] += $count;
            }
            if (in_array($row->status, [OfferStatus::Accepted->value, OfferStatus::Declined->value, OfferStatus::Expired->value], true)) {
                $d['answered'] += $count;
            }
            $drivers[$userId] = $d;
        }

        $names = $drivers === [] ? [] : DB::table('users')->whereIn('id', array_keys($drivers))->pluck('name', 'id')->all();
        $rows = [];
        foreach ($drivers as $userId => $d) {
            $rows[] = ['driver' => (string) ($names[$userId] ?? '#'.$userId), ...$this->measure($d)];
        }
        usort($rows, fn (array $a, array $b) => [$b['deliveries'], $a['driver']] <=> [$a['deliveries'], $b['driver']]);

        $all = $blank;
        foreach ($drivers as $d) {
            foreach (['deliveries', 'promised', 'on_time', 'cash', 'offers', 'accepted', 'answered'] as $key) {
                $all[$key] += $d[$key];
            }
            $all['minutes'] = [...$all['minutes'], ...$d['minutes']];
            $all['stars'] = [...$all['stars'], ...$d['stars']];
        }

        return new ReportResult(
            key: $this->key(),
            filter: $filter,
            columns: [
                Column::text('driver'), Column::int('deliveries'), Column::percent('on_time'), Column::minutes('avg_delivery'),
                Column::decimal('avg_rating'), Column::int('ratings'), Column::int('offers'), Column::percent('acceptance_rate'),
                Column::money('cash_collected'),
            ],
            rows: $rows,
            totals: ['driver' => Names::total(), ...$this->measure($all)],
            currency: $filter->currency,
            chart: ['label' => 'driver', 'value' => 'deliveries'],
        );
    }

    /**
     * @param  array{deliveries: int, promised: int, on_time: int, minutes: list<float>, stars: list<int>, cash: int, offers: int, accepted: int, answered: int}  $d
     * @return array{deliveries: int, on_time: float|null, avg_delivery: float|null, avg_rating: float|null, ratings: int, offers: int, acceptance_rate: float|null, cash_collected: int}
     */
    private function measure(array $d): array
    {
        return [
            'deliveries' => $d['deliveries'],
            'on_time' => Stats::pct($d['on_time'], $d['promised']),
            'avg_delivery' => Stats::avg($d['minutes']),
            'avg_rating' => Stats::avg($d['stars'], 2),
            'ratings' => count($d['stars']),
            'offers' => $d['offers'],
            'acceptance_rate' => Stats::pct($d['accepted'], $d['answered']),
            'cash_collected' => $d['cash'],
        ];
    }
}
