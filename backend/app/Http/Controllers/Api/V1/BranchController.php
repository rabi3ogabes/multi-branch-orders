<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\DriveThru\PickupTimes;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\BranchResource;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

class BranchController extends Controller
{
    public function show(Branch $branch): BranchResource
    {
        abort_unless($branch->is_active, 404);

        return (new BranchResource($branch->load(['brand', 'hourExceptions'])))->withZone();
    }

    /**
     * Drive-thru "at a time I choose": the pickup times the branch offers,
     * every quarter hour from half an hour ahead to the end of tomorrow,
     * while it is open (UTC; `timezone` is the branch's clock).
     */
    public function pickupTimes(Branch $branch, PickupTimes $times): JsonResponse
    {
        abort_unless($branch->is_active && $branch->drive_thru, 404);

        return response()->json(['data' => [
            'timezone' => $branch->timezone,
            'step_minutes' => PickupTimes::STEP_MINUTES,
            'times' => array_map(fn (CarbonImmutable $at): string => $at->toIso8601ZuluString(), $times->for($branch->load('hourExceptions'))),
        ]]);
    }
}
