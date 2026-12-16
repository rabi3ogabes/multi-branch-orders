<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branches\ZoneService;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\BranchResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Who delivers here?" for an address pin. With `brand`, only that brand's
 * branches; the first result is the one the order will be routed to.
 */
class ZoneController extends Controller
{
    public function __invoke(Request $request, ZoneService $zones): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'brand_id' => ['sometimes', 'integer'],
        ]);

        $matches = $zones->branchesCovering(
            (float) $validated['lat'],
            (float) $validated['lng'],
            isset($validated['brand_id']) ? (int) $validated['brand_id'] : null,
        );

        $matches->pluck('branch')->each->load('hourExceptions');

        return response()->json([
            'data' => $matches->map(fn (array $m) => (new BranchResource($m['branch']))->distance($m['distance_km'])->resolve($request))->values(),
            'meta' => ['covered' => $matches->isNotEmpty()],
        ]);
    }
}
