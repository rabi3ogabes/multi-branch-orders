<?php

namespace App\Domain\Dispatch;

use App\Domain\Branches\Models\Branch;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;

/**
 * A driver marks "arrived" (at the restaurant or at the customer) only within
 * `delivery.arrival_radius_m` of it: 300 m by default. An admin picks another
 * distance, or 0 to trust the tap anywhere, for the company, a brand or a
 * branch.
 *
 * The position is the fix the phone sends with the tap, else the driver's
 * last upload when it is recent. A fix's own accuracy widens the circle by
 * up to 100 m, so a weak signal at the door doesn't lock the driver out.
 * A place with no coordinates isn't checked.
 */
final class ArrivalCheck
{
    public const PLACE_BRANCH = 'branch';

    public const PLACE_CUSTOMER = 'customer';

    /** The most a fix's accuracy widens the radius by. */
    private const MAX_ACCURACY_ALLOWANCE_M = 100;

    /** The smallest radius checked: GPS can't place a phone closer than this. */
    private const MIN_RADIUS_M = 10;

    /** The radius in metres where the check is on, else null (set to 0). */
    public static function radiusFor(SettingScope $scope): ?int
    {
        $radius = (int) app(SettingsService::class)->get('delivery.arrival_radius_m', $scope, 300);

        return $radius > 0 ? max(self::MIN_RADIUS_M, $radius) : null;
    }

    public static function radiusForBranch(Branch $branch): ?int
    {
        return self::radiusFor(new SettingScope($branch->company_id, $branch->brand_id, $branch->id));
    }

    /** @throws DispatchError 422 errors.location: too far, or no position at all */
    public static function atBranch(Driver $driver, Branch $branch, ?DriverFix $fix, CarbonImmutable $now): void
    {
        self::assertNear(
            $driver,
            $fix,
            $branch->lat,
            $branch->lng,
            self::radiusForBranch($branch),
            self::PLACE_BRANCH,
            $now,
        );
    }

    /** @throws DispatchError 422 errors.location: too far, or no position at all */
    public static function atCustomer(Driver $driver, Order $order, ?DriverFix $fix, CarbonImmutable $now): void
    {
        self::assertNear(
            $driver,
            $fix,
            $order->delivery_lat === null ? null : (float) $order->delivery_lat,
            $order->delivery_lng === null ? null : (float) $order->delivery_lng,
            self::radiusFor(new SettingScope($order->company_id, $order->brand_id, $order->branch_id)),
            self::PLACE_CUSTOMER,
            $now,
        );
    }

    /** How recent the driver's last upload must be to stand in for a fix. */
    public static function freshSeconds(): int
    {
        return (int) config('platform.dispatch.arrival_fix_seconds', 120);
    }

    private static function assertNear(
        Driver $driver,
        ?DriverFix $fix,
        ?float $lat,
        ?float $lng,
        ?int $radius,
        string $place,
        CarbonImmutable $now,
    ): void {
        if ($radius === null || $lat === null || $lng === null) {
            return;
        }

        $fix ??= self::lastFix($driver, $now);
        if ($fix === null) {
            throw DispatchError::locationUnknown();
        }

        $meters = Geo::distanceKm($fix->lat, $fix->lng, $lat, $lng) * 1000;
        $allowance = min(self::MAX_ACCURACY_ALLOWANCE_M, max(0.0, $fix->accuracyM ?? 0.0));
        if ($meters > $radius + $allowance) {
            throw DispatchError::tooFar($place, (int) round($meters), $radius);
        }
    }

    private static function lastFix(Driver $driver, CarbonImmutable $now): ?DriverFix
    {
        if (! $driver->hasLocation() || ! $driver->seenWithin(self::freshSeconds(), $now)) {
            return null;
        }

        return new DriverFix((float) $driver->last_lat, (float) $driver->last_lng);
    }
}
