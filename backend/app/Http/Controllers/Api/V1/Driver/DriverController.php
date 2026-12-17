<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Domain\Dispatch\Models\Trip;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Orders\Models\Order;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Shared lookups for the driver app: the signed-in driver's profile, and
 * their own trips and orders (anything else answers 404).
 */
abstract class DriverController extends Controller
{
    protected function driver(Request $request): Driver
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $driver = Driver::forUser($user);
        abort_if($driver === null, 403, __('driver.errors.no_profile'));
        $driver->setRelation('user', $user);

        return $driver;
    }

    protected function ownTrip(Driver $driver, int $tripId): Trip
    {
        return Trip::withoutGlobalScopes()
            ->whereKey($tripId)
            ->where('driver_id', $driver->id)
            ->firstOrFail();
    }

    protected function ownOrder(Driver $driver, string $code): Order
    {
        return Order::withoutGlobalScopes()
            ->where('code', strtoupper($code))
            ->whereIn('trip_id', Trip::withoutGlobalScopes()->select('id')->where('driver_id', $driver->id))
            ->firstOrFail();
    }
}
