<?php

namespace App\Domain\Analytics\PrepTime;

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Models\Order;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use SplMinHeap;

/**
 * Turns a branch's finished orders into training samples.
 *
 * A sample is an order accepted inside the window that reached Ready:
 * target = minutes from accepted_at to ready_actual_at (seconds / 60, so
 * not rounded like actual_prep_min). Its lines come from the order items'
 * snapshot of prep minutes, so later menu edits do not rewrite history.
 *
 * The queue at accept time is rebuilt from timestamps: the orders of the
 * branch accepted earlier and not yet ready (or cancelled) at that moment.
 * One sweep in accept order with a min-heap of finish times does this in
 * O(n log n); orders accepted up to 12 hours before the window are read
 * too, so the first samples see their real queue.
 */
final class PrepHistory
{
    private const CONTEXT_HOURS = 12;

    private const ITEM_CHUNK = 500;

    public function __construct(private readonly PrepSettings $settings) {}

    /**
     * @return list<PrepSample> oldest accept first
     */
    public function samples(Branch $branch, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $orders = Order::withoutGlobalScopes()
            ->where('branch_id', $branch->id)
            ->whereNotNull('accepted_at')
            ->where('accepted_at', '>=', $from->subHours(self::CONTEXT_HOURS))
            ->where('accepted_at', '<', $to)
            ->orderBy('accepted_at')
            ->orderBy('id')
            ->get(['id', 'accepted_at', 'ready_actual_at', 'actual_prep_min', 'cancelled_at']);

        $queues = [];
        $kitchen = new SplMinHeap;
        foreach ($orders as $order) {
            $accepted = $order->accepted_at;
            if ($accepted === null) {
                continue;
            }
            while (! $kitchen->isEmpty() && $kitchen->top() <= $accepted->getTimestamp()) {
                $kitchen->extract();
            }
            $queues[$order->id] = $kitchen->count();
            $finished = $order->ready_actual_at ?? $order->cancelled_at;
            $kitchen->insert($finished === null ? PHP_INT_MAX : $finished->getTimestamp());
        }

        // An order a manager set past "ready" by hand has no prep time to learn from.
        $finished = $orders->filter(fn (Order $o) => $o->accepted_at !== null && $o->accepted_at->greaterThanOrEqualTo($from)
            && $o->actual_prep_min !== null
            && $o->ready_actual_at !== null && $o->ready_actual_at->greaterThanOrEqualTo($o->accepted_at));
        $lines = $this->lines($finished->pluck('id')->all());

        $queueFactor = $this->settings->queueFactor($branch);
        $weekend = $this->settings->weekendDays($branch);
        $samples = [];
        foreach ($finished as $order) {
            $orderLines = $lines[$order->id] ?? [];
            if ($orderLines === [] || $order->accepted_at === null || $order->ready_actual_at === null) {
                continue;
            }
            $queue = $queues[$order->id] ?? 0;
            $v1 = PrepFeatures::v1Minutes($orderLines, $queue, $queueFactor);
            $samples[] = new PrepSample(
                PrepFeatures::vector($orderLines, $queue, $v1, $order->accepted_at->setTimezone($branch->timezone), $weekend),
                ($order->ready_actual_at->getTimestamp() - $order->accepted_at->getTimestamp()) / 60,
                PrepFeatures::slowest($orderLines),
                $order->accepted_at,
            );
        }

        return $samples;
    }

    /**
     * @param  array<int, int>  $orderIds
     * @return array<int, list<array{minutes: int, quantity: int}>>
     */
    private function lines(array $orderIds): array
    {
        $lines = [];
        foreach (array_chunk($orderIds, self::ITEM_CHUNK) as $chunk) {
            $rows = DB::table('order_items')->whereIn('order_id', $chunk)->orderBy('id')->get(['order_id', 'prep_minutes', 'quantity']);
            foreach ($rows as $row) {
                $lines[(int) $row->order_id][] = ['minutes' => (int) $row->prep_minutes, 'quantity' => (int) $row->quantity];
            }
        }

        return $lines;
    }
}
