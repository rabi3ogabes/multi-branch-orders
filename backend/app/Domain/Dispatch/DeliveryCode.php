<?php

namespace App\Domain\Dispatch;

use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;

/**
 * Whether a delivery needs the customer's 4-digit code (`delivery.require_code`,
 * on by default; an admin can turn it off for the company, a brand or a branch).
 * Read at delivery time, so switching it applies to orders already on the road.
 */
final class DeliveryCode
{
    public static function requiredFor(Order $order): bool
    {
        $scope = new SettingScope($order->company_id, $order->brand_id, $order->branch_id);

        return (bool) app(SettingsService::class)->get('delivery.require_code', $scope, true);
    }
}
