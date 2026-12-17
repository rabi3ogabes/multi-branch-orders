<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Domain\Dispatch\Enums\OfferStatus;
use App\Domain\Dispatch\TripFlow;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Drivers\Models\DriverOffer;
use App\Http\Requests\Api\V1\Driver\DeclineOfferRequest;
use App\Http\Resources\V1\Driver\OfferResource;
use App\Http\Resources\V1\Driver\TripResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** D4 current offer, D5 accept, D6 decline. */
class DriverOfferController extends DriverController
{
    public function current(Request $request): OfferResource|JsonResponse
    {
        $driver = $this->driver($request);

        $offer = DriverOffer::query()
            ->where('driver_id', $driver->id)
            ->where('status', OfferStatus::Pending)
            ->where('expires_at', '>', CarbonImmutable::now())
            ->latest('id')
            ->first();

        return $offer === null ? response()->json(['data' => null]) : new OfferResource($offer);
    }

    public function accept(Request $request, int $offer, TripFlow $flow): TripResource
    {
        $driver = $this->driver($request);

        return new TripResource($flow->accept($driver, $this->own($driver, $offer)));
    }

    public function decline(DeclineOfferRequest $request, int $offer, TripFlow $flow): JsonResponse
    {
        $driver = $this->driver($request);
        $model = $this->own($driver, $offer);
        $reason = $request->validated('reason');

        $flow->decline($driver, $model, $reason === null ? null : (string) $reason);

        return response()->json(['data' => ['id' => $model->id, 'status' => OfferStatus::Declined->value]]);
    }

    /** The driver's own offer; anyone else's answers 404 like an unknown id. */
    private function own(Driver $driver, int $offer): DriverOffer
    {
        return DriverOffer::query()->where('driver_id', $driver->id)->findOrFail($offer);
    }
}
