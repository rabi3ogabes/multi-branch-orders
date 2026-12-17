<?php

namespace App\Domain\Orders\Reports;

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A branch's day in numbers, for the manager screens: KPIs and the shift's
 * cash summary. A "day" is a calendar day in the branch's timezone; orders
 * belong to the day they were placed. Hour buckets are worked out in PHP so
 * the same code runs on SQLite and PostgreSQL.
 */
final class BranchReports
{
    /**
     * @return array<string, mixed>
     */
    public function kpis(Branch $branch, string $date): array
    {
        $orders = $this->ordersOn($branch, $date);
        $completed = $orders->filter(fn (Order $o) => $o->status === OrderStatus::Delivered);
        $cancelled = $orders->filter(fn (Order $o) => $o->status->isCancellation() || $o->status === OrderStatus::FailedDelivery);
        $revenue = (int) $completed->sum('total');

        $prepTimes = $orders->pluck('actual_prep_min')->filter(fn ($m) => $m !== null);
        $readied = $orders->filter(fn (Order $o) => $o->ready_actual_at !== null && $o->ready_at !== null);
        $late = $readied->filter(fn (Order $o) => $o->ready_at !== null && $o->ready_actual_at?->greaterThan($o->ready_at) === true);

        $byHour = [];
        foreach ($orders as $order) {
            $hour = (int) $order->created_at->setTimezone($branch->timezone)->format('G');
            $byHour[$hour] ??= ['hour' => $hour, 'orders' => 0, 'revenue' => 0];
            $byHour[$hour]['orders']++;
            if ($order->status === OrderStatus::Delivered) {
                $byHour[$hour]['revenue'] += $order->total;
            }
        }
        ksort($byHour);

        return [
            'date' => $date,
            'orders' => $orders->count(),
            'completed' => $completed->count(),
            'cancelled' => $cancelled->count(),
            'revenue' => $revenue,
            'avg_ticket' => $completed->isEmpty() ? 0 : (int) round($revenue / $completed->count()),
            'avg_prep_min' => $prepTimes->isEmpty() ? 0.0 : round((float) $prepTimes->avg(), 1),
            'late_percent' => $readied->isEmpty() ? 0.0 : round($late->count() * 100 / $readied->count(), 1),
            // Ratings arrive in Phase 7.
            'rating' => null,
            'by_hour' => array_values($byHour),
            'currency' => (string) config('platform.currency'),
        ];
    }

    /**
     * Money taken on delivered orders by method, refunds, and cash still to
     * be collected at the counter for open pickup orders.
     *
     * @return array<string, mixed>
     */
    public function cash(Branch $branch, string $date): array
    {
        $orders = $this->ordersOn($branch, $date);
        $delivered = $orders->filter(fn (Order $o) => $o->status === OrderStatus::Delivered);
        $byMethod = fn (PaymentMethod $method) => $delivered->filter(fn (Order $o) => $o->payment_method === $method);
        $refunds = $orders->filter(fn (Order $o) => $o->status === OrderStatus::Refunded);
        $toCollect = $orders->filter(fn (Order $o) => $o->type === OrderType::Pickup
            && $o->payment_method === PaymentMethod::Cash
            && ! $o->status->isFinal()
            && $o->status !== OrderStatus::Placed);

        return [
            'date' => $date,
            'currency' => (string) config('platform.currency'),
            'cash' => $this->tally($byMethod(PaymentMethod::Cash)),
            'card' => $this->tally($byMethod(PaymentMethod::Card)),
            'refunds' => $this->tally($refunds),
            'pickup_cash_to_collect' => (int) $toCollect->sum('total'),
        ];
    }

    /** The branch's local "today". */
    public function today(Branch $branch): string
    {
        return CarbonImmutable::now($branch->timezone)->toDateString();
    }

    /**
     * @param  Collection<int, Order>  $orders
     * @return array{orders: int, amount: int}
     */
    private function tally(Collection $orders): array
    {
        return ['orders' => $orders->count(), 'amount' => (int) $orders->sum('total')];
    }

    /**
     * @return Collection<int, Order>
     */
    private function ordersOn(Branch $branch, string $date): Collection
    {
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $date, $branch->timezone);
        if ($start === null) {
            return collect();
        }

        return Order::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->where('created_at', '>=', $start->utc())
            ->where('created_at', '<', $start->addDay()->utc())
            ->get([
                'id', 'type', 'status', 'total', 'payment_method', 'created_at',
                'ready_at', 'ready_actual_at', 'actual_prep_min',
            ]);
    }
}
