<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Orders\Models\Order;
use App\Domain\Tracking\TrackingPresenter;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * C9: the public tracking link. A wrong or missing token answers exactly
 * like an unknown code (404), so codes can't be probed.
 */
class TrackingController extends Controller
{
    public function __invoke(Request $request, string $code, TrackingPresenter $presenter): JsonResponse
    {
        $token = $request->query('k');
        $order = is_string($token) && $token !== ''
            ? Order::withoutGlobalScopes()->where('code', $code)->first()
            : null;

        abort_if($order === null || $order->tracking_token === null || ! hash_equals($order->tracking_token, (string) $token), 404);

        return response()->json(['data' => $presenter->present($order)])
            ->header('Cache-Control', 'no-store')
            ->header('X-Robots-Tag', 'noindex');
    }
}
