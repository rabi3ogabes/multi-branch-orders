<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Reorder;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/** C6: a past order rebuilt as a cart against today's menu. */
class ReorderController extends Controller
{
    public function __invoke(Order $order, Reorder $reorder): JsonResponse
    {
        $this->authorize('reorder', $order);

        return response()->json(['data' => $reorder->draft($order)]);
    }
}
