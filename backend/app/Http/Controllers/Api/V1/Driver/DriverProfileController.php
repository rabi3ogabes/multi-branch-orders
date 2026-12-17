<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Domain\Dispatch\ShiftService;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Http\Requests\Api\V1\Driver\DriverStatusRequest;
use App\Http\Resources\V1\Driver\DriverProfileResource;
use Illuminate\Http\Request;

/** D1 profile, D2 online/offline. */
class DriverProfileController extends DriverController
{
    public function me(Request $request): DriverProfileResource
    {
        return new DriverProfileResource($this->driver($request));
    }

    /** Going online opens a shift; offline closes it. Repeating is harmless. */
    public function status(DriverStatusRequest $request, ShiftService $shifts): DriverProfileResource
    {
        $driver = $this->driver($request);

        if ($request->online()) {
            abort_unless($driver->active, 403, __('driver.errors.inactive'));
            if ($driver->status === DriverStatus::Offline) {
                $shifts->goOnline($driver);
            }
        } elseif ($driver->status !== DriverStatus::Offline) {
            $shifts->goOffline($driver);
        }

        return new DriverProfileResource($driver->refresh());
    }
}
