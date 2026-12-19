<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** A car for drive-thru: plate and colour, the make if the customer likes. */
class StoreVehicleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plate' => ['required', 'string', 'max:15'],
            'color' => ['required', 'string', 'max:30'],
            'make' => ['sometimes', 'nullable', 'string', 'max:40'],
            'is_default' => ['sometimes', 'boolean'],
        ];
    }
}
