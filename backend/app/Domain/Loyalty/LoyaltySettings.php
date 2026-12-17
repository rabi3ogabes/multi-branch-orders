<?php

namespace App\Domain\Loyalty;

use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;

/**
 * The loyalty and referral settings for one company or brand
 * (`loyalty.*`, `referral.*`).
 */
final readonly class LoyaltySettings
{
    public function __construct(
        public bool $enabled,
        public int $pointsPerUnit,
        public int $pointValue,
        public int $maxRedeemPercent,
        public int $minRedeemPoints,
        public int $referrerPoints,
        public int $refereePoints,
    ) {}

    public static function for(?SettingScope $scope): self
    {
        $settings = app(SettingsService::class);
        $get = fn (string $key, int|bool $default) => $settings->get($key, $scope, $default);

        return new self(
            enabled: (bool) $get('loyalty.enabled', true),
            pointsPerUnit: max(0, (int) $get('loyalty.points_per_unit', 1)),
            pointValue: max(1, (int) $get('loyalty.point_value', 5)),
            maxRedeemPercent: min(100, max(0, (int) $get('loyalty.max_redeem_percent', 50))),
            minRedeemPoints: max(0, (int) $get('loyalty.min_redeem_points', 100)),
            referrerPoints: max(0, (int) $get('referral.referrer_points', 500)),
            refereePoints: max(0, (int) $get('referral.referee_points', 250)),
        );
    }

    /** Brand-level settings fall back to the company's. */
    public static function forBrand(int $companyId, int $brandId): self
    {
        return self::for(new SettingScope($companyId, $brandId));
    }

    /**
     * Points earned on a subtotal (minor units): one batch per major
     * currency unit, rounded down.
     */
    public function pointsFor(int $subtotal): int
    {
        return intdiv(max(0, $subtotal) * $this->pointsPerUnit, 100);
    }

    /** The most points that may pay for this subtotal. */
    public function capFor(int $subtotal): int
    {
        return intdiv(max(0, $subtotal) * $this->maxRedeemPercent, 100 * $this->pointValue);
    }
}
