<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Orders\Enums\OrderType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A cart to route and price. Delivery needs a saved address or a pin, and
 * may name the branch the customer picked; pickup and drive-thru need the
 * branch.
 */
class QuoteRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'brand_id' => ['required', 'integer', Rule::exists('brands', 'id')->where('is_active', true)],
            'type' => ['required', Rule::enum(OrderType::class)],
            'address_id' => ['sometimes', 'integer'],
            'lat' => ['exclude_with:address_id', 'required_if:type,delivery', 'numeric', 'between:-90,90'],
            'lng' => ['exclude_with:address_id', 'required_if:type,delivery', 'numeric', 'between:-180,180'],
            // Delivery: optional, the branch the customer picked (used when it delivers there).
            'branch_id' => ['required_if:type,pickup,drive_thru', 'nullable', 'integer'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'items.*.option_ids' => ['sometimes', 'array', 'max:30'],
            'items.*.option_ids.*' => ['integer'],
            'items.*.notes' => ['sometimes', 'nullable', 'string', 'max:200'],
            'coupon_code' => ['sometimes', 'nullable', 'string', 'max:32'],
            // Loyalty points to spend; applied only for a signed-in customer.
            'points' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:10000000'],
        ];
    }
}
