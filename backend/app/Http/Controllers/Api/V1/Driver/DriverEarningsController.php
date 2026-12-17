<?php

namespace App\Http\Controllers\Api\V1\Driver;

use App\Domain\Dispatch\EarningsReport;
use App\Domain\Drivers\Models\DriverCashEntry;
use App\Domain\Drivers\Models\DriverShift;
use App\Http\Requests\Api\V1\Driver\EarningsRequest;
use App\Http\Resources\V1\Driver\CashEntryResource;
use App\Http\Resources\V1\Driver\ShiftResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** D13 earnings, D14 shift history, D15 cash in hand and ledger. */
class DriverEarningsController extends DriverController
{
    public function earnings(EarningsRequest $request, EarningsReport $report): JsonResponse
    {
        return response()->json(['data' => $report->for($this->driver($request), $request->period())]);
    }

    public function shifts(Request $request): AnonymousResourceCollection
    {
        $driver = $this->driver($request);

        $shifts = DriverShift::withoutGlobalScopes()
            ->where('driver_id', $driver->id)
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(20);

        return ShiftResource::collection($shifts);
    }

    public function cash(Request $request): JsonResponse
    {
        $driver = $this->driver($request);
        $driver->loadMissing('company');

        $ledger = DriverCashEntry::withoutGlobalScopes()
            ->where('driver_id', $driver->id)
            ->with('order')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json(['data' => [
            'cash_in_hand' => $driver->cash_in_hand,
            'cash_limit' => $driver->cash_limit,
            'currency' => $driver->company->currency,
            'ledger' => CashEntryResource::collection($ledger)->resolve($request),
        ]]);
    }
}
