<?php

namespace App\Http\Requests\Api\V1\Driver;

use Illuminate\Foundation\Http\FormRequest;

/** D9: the order codes the driver checked off at the counter. */
class PickupRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'order_codes' => ['required', 'array', 'min:1', 'max:10'],
            'order_codes.*' => ['required', 'string', 'max:12'],
        ];
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_values(array_map(fn (mixed $c): string => (string) $c, (array) $this->validated('order_codes')));
    }
}
