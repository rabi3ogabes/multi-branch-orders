<?php

namespace App\Domain\Loyalty;

use App\Domain\Loyalty\Enums\Tier;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;

/**
 * The loyalty and referral settings for one company or brand
 * (`loyalty.*`, `referral.*`).
 *
 * Tiers: thresholds are qualifying points (base rate, last 12 months);
 * multipliers are percentages (125 = 1.25× points, also on the birthday
 * gift); free deliveries are per calendar month. Bronze needs no points and
 * has no free deliveries.
 */
final readonly class LoyaltySettings
{
    /**
     * @param  array<string, int>  $tierThresholds  tier value → qualifying points needed
     * @param  array<string, int>  $tierMultipliers  tier value → percent
     * @param  array<string, int>  $tierFreeDeliveries  tier value → free deliveries a month
     */
    public function __construct(
        public bool $enabled,
        public int $pointsPerUnit,
        public int $pointValue,
        public int $maxRedeemPercent,
        public int $minRedeemPoints,
        public int $referrerPoints,
        public int $refereePoints,
        public array $tierThresholds = ['bronze' => 0, 'silver' => 1000, 'gold' => 3000, 'platinum' => 7500],
        public array $tierMultipliers = ['bronze' => 100, 'silver' => 125, 'gold' => 150, 'platinum' => 200],
        public array $tierFreeDeliveries = ['bronze' => 0, 'silver' => 0, 'gold' => 1, 'platinum' => 3],
        public int $expiryMonths = 12,
    ) {}

    public static function for(?SettingScope $scope): self
    {
        $settings = app(SettingsService::class);
        $get = fn (string $key, int|bool $default) => $settings->get($key, $scope, $default);

        $silver = max(1, (int) $get('loyalty.tier_silver_points', 1000));
        $gold = max($silver, (int) $get('loyalty.tier_gold_points', 3000));
        $platinum = max($gold, (int) $get('loyalty.tier_platinum_points', 7500));

        $multipliers = [];
        $free = ['bronze' => 0];
        foreach (Tier::cases() as $tier) {
            $multipliers[$tier->value] = min(1000, max(100, (int) $get('loyalty.tier_'.$tier->value.'_multiplier', 100)));
            if ($tier !== Tier::Bronze) {
                $free[$tier->value] = min(31, max(0, (int) $get('loyalty.tier_'.$tier->value.'_free_deliveries', 0)));
            }
        }

        return new self(
            enabled: (bool) $get('loyalty.enabled', true),
            pointsPerUnit: max(0, (int) $get('loyalty.points_per_unit', 1)),
            pointValue: max(1, (int) $get('loyalty.point_value', 5)),
            maxRedeemPercent: min(100, max(0, (int) $get('loyalty.max_redeem_percent', 50))),
            minRedeemPoints: max(0, (int) $get('loyalty.min_redeem_points', 100)),
            referrerPoints: max(0, (int) $get('referral.referrer_points', 500)),
            refereePoints: max(0, (int) $get('referral.referee_points', 250)),
            tierThresholds: ['bronze' => 0, 'silver' => $silver, 'gold' => $gold, 'platinum' => $platinum],
            tierMultipliers: $multipliers,
            tierFreeDeliveries: $free,
            expiryMonths: min(120, max(0, (int) $get('loyalty.points_expire_months', 12))),
        );
    }

    /** Brand-level settings fall back to the company's. */
    public static function forBrand(int $companyId, int $brandId): self
    {
        return self::for(new SettingScope($companyId, $brandId));
    }

    /** Company-level settings (tiers and expiry are company-wide, like the balance). */
    public static function forCompany(?int $companyId): self
    {
        return self::for(new SettingScope($companyId));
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

    /** The highest tier these qualifying points reach. */
    public function tierFor(int $qualifyingPoints): Tier
    {
        $reached = Tier::Bronze;
        foreach (Tier::cases() as $tier) {
            if ($qualifyingPoints >= $this->tierThresholds[$tier->value]) {
                $reached = $tier;
            }
        }

        return $reached;
    }

    /** Percent: 100 = 1×. */
    public function multiplierFor(Tier $tier): int
    {
        return $this->tierMultipliers[$tier->value] ?? 100;
    }

    public function freeDeliveriesFor(Tier $tier): int
    {
        return $this->tierFreeDeliveries[$tier->value] ?? 0;
    }

    public function thresholdFor(Tier $tier): int
    {
        return $this->tierThresholds[$tier->value];
    }
}
