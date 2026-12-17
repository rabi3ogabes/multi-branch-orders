<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Domain\Dispatch\LocationIngest;
use App\Domain\Drivers\Enums\DriverStatus;
use App\Http\Requests\Api\V1\Driver\DriverLocationsRequest;
use Illuminate\Http\JsonResponse;

/** D3: batched location points. */
class DriverLocationController extends DriverController
{
    public function store(DriverLocationsRequest $request, LocationIngest $ingest): JsonResponse
    {
        $driver = $this->driver($request);
        $accepted = $ingest->ingest($driver, $request->points());
        $interval = (array) config('platform.dispatch.location_interval');

        return response()->json(['data' => [
            'accepted' => $accepted,
            'next_interval_s' => (int) ($driver->status === DriverStatus::OnTrip ? ($interval['on_trip_s'] ?? 4) : ($interval['idle_s'] ?? 45)),
        ]]);
    }
}
