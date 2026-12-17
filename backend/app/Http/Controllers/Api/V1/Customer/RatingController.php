<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Ratings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Customer\RateOrderRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** C7: rate the food and the delivery, once. */
class RatingController extends Controller
{
    public function __invoke(RateOrderRequest $request, Order $order, Ratings $ratings): JsonResponse
    {
        $this->authorize('rate', $order);

        /** @var User $user */
        $user = $request->user();
        $rating = $ratings->rate(
            $order,
            Customer::for($user),
            $request->integer('food_stars'),
            $request->filled('delivery_stars') ? $request->integer('delivery_stars') : null,
            array_values(array_map(strval(...), (array) $request->input('tags', []))),
            $request->filled('comment') ? (string) $request->input('comment') : null,
        );

        return response()->json(['data' => $rating->present()], 201);
    }
}
