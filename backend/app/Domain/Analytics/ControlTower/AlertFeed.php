<?php

namespace App\Domain\Analytics\ControlTower;

use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Analytics\ControlTower\Models\ControlTowerAlert;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Writes and acknowledges control tower alerts. Every writer goes through
 * here, so the text, the subject key and the duplicate rules stay in one
 * place:
 *
 * - order alerts (unaccepted, SLA breach, low rating) are written once per
 *   order and kind;
 * - branch and driver alerts are written once per subject and kind within
 *   a window the caller chooses (the anomaly cooldown, the pause length).
 */
final class AlertFeed
{
    /**
     * @param  array<string, string|int|float>  $replace  placeholders of the title and body
     * @param  array<string, mixed>  $meta  figures behind the alert
     */
    public function record(
        AlertKind $kind,
        AlertSeverity $severity,
        int $companyId,
        ?int $brandId = null,
        ?int $branchId = null,
        ?int $driverId = null,
        ?int $orderId = null,
        array $replace = [],
        array $meta = [],
        ?CarbonImmutable $now = null,
    ): ControlTowerAlert {
        $now ??= CarbonImmutable::now();
        $locale = (string) config('app.locale', 'en');
        $replace = array_map(static fn (string|int|float $v): string => (string) $v, $replace);
        $body = __('control_tower.alerts.'.$kind->value.'.body', $replace, $locale);

        return ControlTowerAlert::query()->create([
            'company_id' => $companyId,
            'brand_id' => $brandId,
            'branch_id' => $branchId,
            'driver_id' => $driverId,
            'order_id' => $orderId,
            'kind' => $kind,
            'severity' => $severity,
            'subject_key' => self::subject($branchId, $driverId, $orderId),
            'title' => mb_substr((string) __('control_tower.alerts.'.$kind->value.'.title', $replace, $locale), 0, 255),
            'body' => is_string($body) ? mb_substr($body, 0, 500) : null,
            'meta' => ['replace' => $replace, ...$meta],
            'created_at' => $now,
        ]);
    }

    /** Whether an alert of this kind about this subject exists (since $since, or ever). */
    public function exists(AlertKind $kind, ?int $branchId = null, ?int $driverId = null, ?int $orderId = null, ?CarbonImmutable $since = null): bool
    {
        return ControlTowerAlert::query()
            ->where('kind', $kind->value)
            ->where('subject_key', self::subject($branchId, $driverId, $orderId))
            ->when($since !== null, fn ($q) => $q->where('created_at', '>=', $since))
            ->exists();
    }

    /** @return bool false when it was already acknowledged */
    public function acknowledge(ControlTowerAlert $alert, User $by, ?CarbonImmutable $now = null): bool
    {
        $updated = ControlTowerAlert::query()
            ->whereKey($alert->id)
            ->whereNull('acknowledged_at')
            ->update(['acknowledged_by' => $by->id, 'acknowledged_at' => $now ?? CarbonImmutable::now()]);

        $alert->refresh();

        return $updated === 1;
    }

    /**
     * The most specific entity named: the order, else the driver, else the branch.
     */
    public static function subject(?int $branchId, ?int $driverId, ?int $orderId): string
    {
        return match (true) {
            $orderId !== null => 'order:'.$orderId,
            $driverId !== null => 'driver:'.$driverId,
            $branchId !== null => 'branch:'.$branchId,
            default => 'company',
        };
    }
}
