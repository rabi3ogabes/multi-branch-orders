<?php

namespace App\Domain\Analytics\ControlTower\Listeners;

use App\Domain\Analytics\ControlTower\AlertFeed;
use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Notifications\Managers\ManagerAlertRaised;
use App\Domain\Notifications\Managers\ManagerAlerts;

/**
 * Feed items for the SLA breaches and low ratings the branch managers were
 * alerted about. Once per order and kind. (Unaccepted orders come from the
 * escalation event itself, see RecordUnacceptedEscalation.) A one- or
 * two-star rating is critical, anything else a warning.
 */
final class RecordManagerAlert
{
    public function __construct(private readonly AlertFeed $feed) {}

    public function handle(ManagerAlertRaised $event): void
    {
        $kind = match ($event->kind) {
            ManagerAlerts::SLA_BREACH => AlertKind::SlaBreach,
            ManagerAlerts::CAR_WAITING => AlertKind::CarWaiting,
            ManagerAlerts::LATE_DELIVERY => AlertKind::LateDelivery,
            ManagerAlerts::LOW_RATING => AlertKind::LowRating,
            default => null,
        };
        $order = $event->order;
        if ($kind === null || $this->feed->exists($kind, orderId: $order->id)) {
            return;
        }

        $stars = (int) ($event->extra['stars'] ?? 0);
        $severity = $kind === AlertKind::LowRating && $stars <= 2 ? AlertSeverity::Critical : AlertSeverity::Warning;

        $this->feed->record(
            $kind,
            $severity,
            companyId: $order->company_id,
            brandId: $order->brand_id,
            branchId: $event->branch->id,
            orderId: $order->id,
            replace: [
                'code' => $order->code,
                'branch' => $event->branch->name_en,
                'minutes' => $event->minutes,
                ...$event->extra,
            ],
            meta: ['managers_reached' => $event->reached],
        );
    }
}
