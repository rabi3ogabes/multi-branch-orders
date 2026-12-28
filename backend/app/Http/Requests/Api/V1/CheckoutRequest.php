<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Orders\Enums\PaymentMethod;
use App\Http\Requests\Api\V1\Concerns\TidiesPhone;
use Illuminate\Validation\Rule;

/**
 * Place an order. Send an `Idempotency-Key` header (a UUID per checkout
 * attempt): retrying a timed-out request with the same key returns the
 * same order instead of placing it twice.
 */
class CheckoutRequest extends QuoteRequest
{
    use TidiesPhone;

    public function authorize(): bool
    {
        return (bool) $this->user()?->tokenCan('app:customer');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
            // A pin without a saved address: what the driver needs to find the door.
            'address' => ['sometimes', 'array', 'exclude_with:address_id'],
            'address.label' => ['sometimes', 'string', 'max:40'],
            'address.zone' => ['sometimes', 'nullable', 'string', 'max:10'],
            'address.street' => ['sometimes', 'nullable', 'string', 'max:255'],
            'address.building' => ['sometimes', 'nullable', 'string', 'max:60'],
            'address.floor' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address.apartment' => ['sometimes', 'nullable', 'string', 'max:20'],
            'address.directions' => ['sometimes', 'nullable', 'string', 'max:500'],
            'address.phone' => ['sometimes', 'nullable', 'string', 'max:20', self::PHONE_RULE],
            'address.car_plate' => ['sometimes', 'nullable', 'string', 'max:15'],
            // Keep the pinned point in the customer's addresses for next time.
            'save_address' => ['sometimes', 'boolean'],
            // Drive-thru: a saved car, or one typed now (kept when save_vehicle).
            'vehicle_id' => ['exclude_unless:type,drive_thru', 'sometimes', 'integer'],
            'vehicle' => ['exclude_unless:type,drive_thru', 'exclude_with:vehicle_id', 'required', 'array'],
            'vehicle.plate' => ['exclude_unless:type,drive_thru', 'exclude_with:vehicle_id', 'required', 'string', 'max:15'],
            'vehicle.color' => ['exclude_unless:type,drive_thru', 'exclude_with:vehicle_id', 'required', 'string', 'max:30'],
            'vehicle.make' => ['exclude_unless:type,drive_thru', 'exclude_with:vehicle_id', 'sometimes', 'nullable', 'string', 'max:40'],
            'save_vehicle' => ['exclude_unless:type,drive_thru', 'sometimes', 'boolean'],
            // Drive-thru: start cooking now, when the customer sets off, or
            // in time for a pickup time they choose (from the branch's pickup-times).
            'start' => ['exclude_unless:type,drive_thru', 'sometimes', 'string', 'in:now,on_the_way,scheduled'],
            'pickup_at' => ['exclude_unless:type,drive_thru', 'exclude_unless:start,scheduled', 'required', 'date'],
            // A friend's code, honoured on the customer's first order only.
            'referral_code' => ['sometimes', 'nullable', 'string', 'max:12'],
            'idempotency_key' => ['required', 'string', 'min:8', 'max:80'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);

        $address = $this->input('address');
        if (is_array($address) && isset($address['phone'])) {
            $this->merge(['address' => [...$address, 'phone' => self::tidyPhone($address['phone'])]]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['idempotency_key.required' => 'Send an Idempotency-Key header (a new UUID for each checkout).'];
    }
}
