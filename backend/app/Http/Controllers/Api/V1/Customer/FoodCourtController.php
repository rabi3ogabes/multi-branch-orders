<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Customers\Storefronts;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** C1: brands delivering to a point, each through its best branch. */
class FoodCourtController extends Controller
{
    public function __invoke(Request $request, Storefronts $storefronts): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return response()->json($storefronts->foodCourt((float) $validated['lat'], (float) $validated['lng']));
    }
}
