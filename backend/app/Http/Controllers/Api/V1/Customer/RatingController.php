<?php

namespace App\Http\Controllers\Api\V1\Customer;

use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Triggers\RatingFollowUp;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Ratings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Customer\RateOrderRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * C7: rate the food and the delivery, once.
 *
 * Besides the rating itself the response carries the follow-up
 * (RatingFollowUp): `review_url` (a 5★ rating at a branch with a Google
 * review link) and `apology_coupon` {code, type, value, expires_at} (a low
 * rating), each null otherwise.
 */
class RatingController extends Controller
{
    public function __invoke(RateOrderRequest $request, Order $order, Ratings $ratings, RatingFollowUp $followUp): JsonResponse
    {
        $this->authorize('rate', $order);

        /** @var User $user */
        $user = $request->user();
        $customer = Customer::for($user);
        $rating = $ratings->rate(
            $order,
            $customer,
            $request->integer('food_stars'),
            $request->filled('delivery_stars') ? $request->integer('delivery_stars') : null,
            array_values(array_map(strval(...), (array) $request->input('tags', []))),
            $request->filled('comment') ? (string) $request->input('comment') : null,
        );

        return response()->json(['data' => [
            ...$rating->present(),
            ...$followUp->handle($rating, $order, $customer),
        ]], 201);
    }
}
