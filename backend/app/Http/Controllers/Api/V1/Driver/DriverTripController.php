<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Domain\Dispatch\TripFlow;
use App\Http\Requests\Api\V1\Driver\ArrivalRequest;
use App\Http\Requests\Api\V1\Driver\PickupRequest;
use App\Http\Resources\V1\Driver\TripResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** D7 current trip, D8 arrived at the branch, D9 pickup. */
class DriverTripController extends DriverController
{
    public function current(Request $request): TripResource|JsonResponse
    {
        $trip = $this->driver($request)->activeTrip();

        return $trip === null ? response()->json(['data' => null]) : new TripResource($trip);
    }

    public function arrivedBranch(ArrivalRequest $request, int $trip, TripFlow $flow): TripResource
    {
        $driver = $this->driver($request);

        return new TripResource($flow->arrivedAtBranch($driver, $this->ownTrip($driver, $trip), fix: $request->fix()));
    }

    public function pickup(PickupRequest $request, int $trip, TripFlow $flow): TripResource
    {
        $driver = $this->driver($request);

        return new TripResource($flow->pickup($driver, $this->ownTrip($driver, $trip), $request->codes()));
    }
}
