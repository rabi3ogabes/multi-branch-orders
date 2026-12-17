<?php

namespace App\Domain\Analytics\ControlTower\Listeners;

use App\Domain\Analytics\ControlTower\AlertFeed;
use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Events\OrderAcceptanceEscalated;

/**
 * Feed item for an order that reached the manager level of the acceptance
 * escalation (the tablet re-alarm alone is not worth HQ's attention).
 * Once per order.
 */
final class RecordUnacceptedEscalation
{
    public function __construct(private readonly AlertFeed $feed) {}

    public function handle(OrderAcceptanceEscalated $event): void
    {
        $order = $event->order;
        if ($event->level < OrderAcceptanceEscalated::MANAGER || $this->feed->exists(AlertKind::Unaccepted, orderId: $order->id)) {
            return;
        }

        $branch = Branch::withoutGlobalScopes()->find($order->branch_id);

        $this->feed->record(
            AlertKind::Unaccepted,
            AlertSeverity::Critical,
            companyId: $order->company_id,
            brandId: $order->brand_id,
            branchId: $order->branch_id,
            orderId: $order->id,
            replace: [
                'code' => $order->code,
                'branch' => $branch === null ? '' : $branch->name_en,
                'minutes' => (int) max(1, round($event->waitingSeconds / 60)),
            ],
            meta: ['waiting_seconds' => $event->waitingSeconds, 'level' => $event->level],
        );
    }
}
