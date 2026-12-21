<?php

namespace App\Domain\Dispatch;

use App\Domain\Branches\Models\Branch;
use App\Domain\Shared\Settings\SettingsService;

/**
 * The dispatch and driver-pay settings that apply at one branch, read once.
 */
final readonly class DispatchSettings
{
    public function __construct(
        public int $offerTimeoutSeconds,
        public float $searchRadiusKm,
        public float $maxRadiusKm,
        public int $arrivalBufferMinutes,
        public int $maxOrdersPerTrip,
        public int $maxBatchDetourMinutes,
        public int $alertAfterMinutes,
        public float $radiusStepKm,
        public int $reassignOfflineSeconds,
        public int $reassignStalledMinutes,
        public int $payBase,
        public int $payPerKm,
        public int $payPerExtraOrder,
        public int $payPeakBonus,
        public string $peakHours,
        public int $reofferAfterMinutes = 2,
    ) {}

    /** Batches never exceed three orders, whatever the setting says. */
    public const HARD_MAX_ORDERS = 3;

    public static function for(Branch $branch): self
    {
        $settings = app(SettingsService::class);
        $scope = $branch->settingScope();
        $get = fn (string $key, mixed $default): mixed => $settings->get($key, $scope, $default);

        return new self(
            offerTimeoutSeconds: max(5, (int) $get('dispatch.offer_timeout_seconds', 30)),
            searchRadiusKm: (float) $get('dispatch.search_radius_km', 5),
            maxRadiusKm: (float) $get('dispatch.max_radius_km', 12),
            arrivalBufferMinutes: (int) $get('dispatch.arrival_buffer_minutes', 2),
            maxOrdersPerTrip: max(1, min(self::HARD_MAX_ORDERS, (int) $get('dispatch.max_orders_per_trip', 3))),
            maxBatchDetourMinutes: (int) $get('dispatch.max_batch_detour_minutes', 8),
            alertAfterMinutes: (int) $get('dispatch.alert_after_minutes', 5),
            radiusStepKm: (float) $get('dispatch.radius_step_km', 2),
            reassignOfflineSeconds: (int) $get('dispatch.reassign_offline_seconds', 90),
            reassignStalledMinutes: (int) $get('dispatch.reassign_stalled_minutes', 4),
            payBase: (int) $get('driver_pay.base', 500),
            payPerKm: (int) $get('driver_pay.per_km', 150),
            payPerExtraOrder: (int) $get('driver_pay.per_extra_order', 300),
            payPeakBonus: (int) $get('driver_pay.peak_bonus', 400),
            peakHours: (string) $get('driver_pay.peak_hours', '12-14,19-23'),
            reofferAfterMinutes: max(1, (int) $get('dispatch.reoffer_after_minutes', 2)),
        );
    }
}
