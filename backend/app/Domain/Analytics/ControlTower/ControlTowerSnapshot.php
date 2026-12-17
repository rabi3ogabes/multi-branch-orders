<?php

namespace App\Domain\Analytics\ControlTower;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Dispatch\Enums\TripStatus;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;

/**
 * The control tower's live KPIs for a scope (see KpiFigures for each
 * figure). Reads raw rows explicitly scoped by company and branch ids, never
 * through the signed-in user, and does all time arithmetic in PHP so it
 * behaves the same on SQLite and PostgreSQL.
 */
final class ControlTowerSnapshot
{
    /** Statuses that bring no revenue. */
    private const LOST = [
        OrderStatus::Rejected, OrderStatus::CancelledByCustomer, OrderStatus::CancelledByBranch,
        OrderStatus::FailedDelivery, OrderStatus::Refunded,
    ];

    public function build(ControlTowerScope $scope, ?CarbonImmutable $now = null): Snapshot
    {
        $now ??= CarbonImmutable::now();

        $branches = Branch::withoutGlobalScopes()
            ->where('company_id', $scope->companyId)
            ->whereIn('id', $scope->branchIds)
            ->orderBy('brand_id')->orderBy('id')
            ->get();

        /** @var array<int, CarbonImmutable> $midnights branch id → start of its day, UTC */
        $midnights = [];
        foreach ($branches as $branch) {
            $midnights[$branch->id] = $now->setTimezone($branch->timezone ?: 'UTC')->startOfDay()->utc();
        }

        $ids = array_values(array_map(static fn (Branch $b): int => $b->id, $branches->all()));
        $figures = $this->orderFigures($ids, $midnights, $now);
        $busy = $this->busyDrivers($ids);

        $rows = [];
        foreach ($branches as $branch) {
            $f = $figures[$branch->id] ?? new KpiFigures;
            $rows[] = new KpiRow(
                id: $branch->id,
                brandId: $branch->brand_id,
                nameEn: $branch->name_en,
                nameAr: $branch->name_ar,
                figures: new KpiFigures(
                    active: $f->active, late: $f->late, unaccepted: $f->unaccepted,
                    driversOnline: null, driversBusy: $busy[$branch->id] ?? 0,
                    accepted: $f->accepted, acceptSeconds: $f->acceptSeconds,
                    delivered: $f->delivered, onTime: $f->onTime,
                    ordersToday: $f->ordersToday, revenue: $f->revenue,
                ),
                status: $branch->effectiveStatus($now),
                timezone: $branch->timezone,
            );
        }

        $brands = [];
        $brandModels = Brand::withoutGlobalScopes()->whereIn('id', $branches->pluck('brand_id')->unique()->all())->orderBy('sort')->orderBy('id')->get();
        foreach ($brandModels as $brand) {
            $sum = new KpiFigures;
            foreach ($rows as $row) {
                if ($row->brandId === $brand->id) {
                    $sum = $sum->plus($row->figures);
                }
            }
            $brands[] = new KpiRow($brand->id, null, $brand->name_en, $brand->name_ar, $sum);
        }

        $totals = new KpiFigures;
        foreach ($rows as $row) {
            $totals = $totals->plus($row->figures);
        }
        [$online, $onTrip] = $this->companyDrivers($scope->companyId);

        $currency = (string) (Company::query()->whereKey($scope->companyId)->value('currency') ?? '');

        return new Snapshot($totals->withDrivers($online, $onTrip), $brands, $rows, $currency, $now);
    }

    /**
     * @param  list<int>  $branchIds
     * @param  array<int, CarbonImmutable>  $midnights
     * @return array<int, KpiFigures>
     */
    private function orderFigures(array $branchIds, array $midnights, CarbonImmutable $now): array
    {
        $earliest = null;
        foreach ($midnights as $midnight) {
            $earliest = $earliest === null || $midnight->lt($earliest) ? $midnight : $earliest;
        }
        if ($branchIds === [] || $earliest === null) {
            return [];
        }

        $active = array_map(fn (OrderStatus $s) => $s->value, OrderStatus::active());
        $counts = [];

        Order::withoutGlobalScopes()
            ->select(['id', 'branch_id', 'status', 'total', 'created_at', 'pending_since', 'accepted_at', 'promised_at', 'delivered_at'])
            ->whereIn('branch_id', $branchIds)
            ->where(fn ($q) => $q->whereIn('status', $active)
                ->orWhere('created_at', '>=', $earliest)
                ->orWhere('accepted_at', '>=', $earliest)
                ->orWhere('delivered_at', '>=', $earliest))
            ->orderBy('id')
            ->chunk(1000, function ($orders) use (&$counts, $midnights, $now) {
                /** @var Order $order */
                foreach ($orders as $order) {
                    $c = $counts[$order->branch_id] ??= array_fill_keys(['active', 'late', 'unaccepted', 'accepted', 'acceptSeconds', 'delivered', 'onTime', 'ordersToday', 'revenue'], 0);
                    $midnight = $midnights[$order->branch_id];

                    if (! $order->status->isFinal()) {
                        $c['active']++;
                        if ($order->promised_at !== null && $order->promised_at->lt($now)) {
                            $c['late']++;
                        }
                        if (in_array($order->status, [OrderStatus::Placed, OrderStatus::PendingAcceptance], true)) {
                            $c['unaccepted']++;
                        }
                    }

                    if ($order->accepted_at !== null && $order->accepted_at->gte($midnight)) {
                        $from = $order->pending_since ?? $order->created_at;
                        $c['accepted']++;
                        $c['acceptSeconds'] += max(0, $order->accepted_at->getTimestamp() - $from->getTimestamp());
                    }

                    if ($order->delivered_at !== null && $order->promised_at !== null && $order->delivered_at->gte($midnight)) {
                        $c['delivered']++;
                        if ($order->delivered_at->lte($order->promised_at)) {
                            $c['onTime']++;
                        }
                    }

                    if ($order->created_at->gte($midnight)) {
                        $c['ordersToday']++;
                        if (! in_array($order->status, self::LOST, true)) {
                            $c['revenue'] += $order->total;
                        }
                    }

                    $counts[$order->branch_id] = $c;
                }
            });

        return array_map(fn (array $c) => new KpiFigures(
            active: $c['active'], late: $c['late'], unaccepted: $c['unaccepted'],
            accepted: $c['accepted'], acceptSeconds: $c['acceptSeconds'],
            delivered: $c['delivered'], onTime: $c['onTime'],
            ordersToday: $c['ordersToday'], revenue: $c['revenue'],
        ), $counts);
    }

    /**
     * Drivers on each branch's open trips (assigned, at the branch, on the road).
     *
     * @param  list<int>  $branchIds
     * @return array<int, int>
     */
    private function busyDrivers(array $branchIds): array
    {
        if ($branchIds === []) {
            return [];
        }

        $busy = [];
        Trip::withoutGlobalScopes()
            ->whereIn('branch_id', $branchIds)
            ->whereIn('status', array_map(fn (TripStatus $s) => $s->value, TripStatus::driverActive()))
            ->whereNotNull('driver_id')
            ->get(['branch_id', 'driver_id'])
            ->groupBy('branch_id')
            ->each(function ($trips, $branchId) use (&$busy) {
                $busy[(int) $branchId] = $trips->pluck('driver_id')->unique()->count();
            });

        return $busy;
    }

    /**
     * @return array{0: int, 1: int} online (available or on a trip), on a trip
     */
    private function companyDrivers(int $companyId): array
    {
        $byStatus = Driver::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('active', true)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $available = (int) ($byStatus[DriverStatus::Available->value] ?? 0);
        $onTrip = (int) ($byStatus[DriverStatus::OnTrip->value] ?? 0);

        return [$available + $onTrip, $onTrip];
    }
}
