<?php

namespace App\Domain\Orders\Pricing;

use App\Domain\Branches\Models\Branch;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;

/**
 * Distance-tiered delivery fee, configurable per company, brand or branch
 * (`delivery.fee_tiers`), with an optional free-delivery threshold.
 */
final class DeliveryFee
{
    public function __construct(private readonly SettingsService $settings) {}

    public function for(Branch $branch, float $distanceKm, int $subtotal): int
    {
        $scope = self::scope($branch);

        $freeOver = (int) $this->settings->get('delivery.free_over', $scope, 0);
        if ($freeOver > 0 && $subtotal >= $freeOver) {
            return 0;
        }

        /** @var list<array{0: int|float, 1: int}> $tiers */
        $tiers = (array) $this->settings->get('delivery.fee_tiers', $scope, []);
        usort($tiers, fn (array $a, array $b) => $a[0] <=> $b[0]);

        $fee = 0;
        foreach ($tiers as [$upToKm, $tierFee]) {
            $fee = (int) $tierFee;
            if ($distanceKm <= (float) $upToKm) {
                break;
            }
        }

        return $fee;
    }

    public function minimumOrder(Branch $branch): int
    {
        return (int) $this->settings->get('delivery.min_order', self::scope($branch), 0);
    }

    public static function scope(Branch $branch): SettingScope
    {
        return $branch->settingScope();
    }
}
