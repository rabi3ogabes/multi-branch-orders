<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/** The branch hands a delivery order to one driver by hand. */
class AssignDriverRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'driver_id' => ['required', 'integer', 'min:1'],
        ];
    }
}
