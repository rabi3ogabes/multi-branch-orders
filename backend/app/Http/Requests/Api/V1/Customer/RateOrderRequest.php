<?php

namespace App\Http\Requests\Api\V1\Customer;

use App\Domain\Orders\Models\Order;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Stars for the food (1–5) and, for deliveries a driver brought, for the
 * delivery; optional tags and a short comment.
 */
class RateOrderRequest extends FormRequest
{
    /**
     * Ownership first: someone else's order answers 403 before the body is
     * validated, so a 422 can't confirm that an order code exists.
     */
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order && $this->user()?->can('rate', $order) === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'food_stars' => ['required', 'integer', 'between:1,5'],
            'delivery_stars' => ['sometimes', 'nullable', 'integer', 'between:1,5'],
            'tags' => ['sometimes', 'nullable', 'array', 'max:10'],
            'tags.*' => ['string', 'max:30', 'regex:/^[a-z][a-z_]*$/'],
            'comment' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
