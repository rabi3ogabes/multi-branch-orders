<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Maps\RouteFinder;
use App\Domain\Orders\Models\Order;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The road from the branch to the door, for the tracking map: asked once
 * the page is open, so tracking never waits on a routing service. Same
 * token rule as the tracking link. `data` is null when no road was found
 * (the map draws a straight line then) or the order isn't delivered.
 */
class TrackingRouteController extends Controller
{
    public function __invoke(Request $request, string $code, RouteFinder $routes): JsonResponse
    {
        $token = $request->query('k');
        $order = is_string($token) && $token !== ''
            ? Order::withoutGlobalScopes()->with('branch')->where('code', $code)->first()
            : null;

        abort_if($order === null || $order->tracking_token === null || ! hash_equals($order->tracking_token, $token), 404);

        $route = $order->isDelivery() && $order->delivery_lat !== null && $order->delivery_lng !== null
            ? $routes->between($order->branch->lat, $order->branch->lng, $order->delivery_lat, $order->delivery_lng)
            : null;

        return response()->json(['data' => $route?->toArray()])
            // The road doesn't change: the browser may keep it for the visit.
            ->header('Cache-Control', 'private, max-age=3600')
            ->header('X-Robots-Tag', 'noindex');
    }
}
