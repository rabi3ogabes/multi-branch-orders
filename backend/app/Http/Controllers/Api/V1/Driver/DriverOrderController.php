<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Domain\Dispatch\TripFlow;
use App\Http\Requests\Api\V1\Driver\ArrivalRequest;
use App\Http\Requests\Api\V1\Driver\DeliverRequest;
use App\Http\Requests\Api\V1\Driver\FailDeliveryRequest;
use App\Http\Resources\V1\Driver\TripResource;

/** D10 arrived at the customer, D11 delivered with proof, D12 failed. */
class DriverOrderController extends DriverController
{
    public function arrived(ArrivalRequest $request, string $code, TripFlow $flow): TripResource
    {
        $driver = $this->driver($request);

        return new TripResource($flow->arrivedAtCustomer($driver, $this->ownOrder($driver, $code), fix: $request->fix()));
    }

    public function deliver(DeliverRequest $request, string $code, TripFlow $flow): TripResource
    {
        $driver = $this->driver($request);

        return new TripResource($flow->deliver(
            $driver,
            $this->ownOrder($driver, $code),
            $request->proofMethod(),
            $request->otp(),
            $request->photo(),
            $request->cashCollected(),
            fix: $request->fix(),
        ));
    }

    public function fail(FailDeliveryRequest $request, string $code, TripFlow $flow): TripResource
    {
        $driver = $this->driver($request);

        return new TripResource($flow->fail($driver, $this->ownOrder($driver, $code), $request->reason(), $request->note()));
    }
}
