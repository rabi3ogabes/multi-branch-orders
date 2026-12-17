<?php

namespace App\Http\Requests\Api\V1\Customer;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Stars for the food (1–5) and, for deliveries a driver brought, for the
 * delivery; optional tags and a short comment.
 */
class RateOrderRequest extends FormRequest
{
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
