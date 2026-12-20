<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Maps\MapTiles;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /map-tiles?lang=ar: the tiles the apps' maps draw, Google's while a
 * Maps provider is switched on in the admin, OpenStreetMap otherwise. Map
 * labels follow the language.
 */
class MapTilesController extends Controller
{
    public function __invoke(Request $request, MapTiles $tiles): JsonResponse
    {
        $lang = $request->validate(['lang' => ['nullable', 'string', 'in:en,ar']])['lang'] ?? null;

        return response()->json(['data' => $tiles->forApps(is_string($lang) ? $lang : 'en')])
            ->header('Cache-Control', 'public, max-age=3600');
    }
}
