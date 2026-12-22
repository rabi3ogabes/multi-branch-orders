<?php

namespace App\Http\Requests\Api\V1\Driver;

use App\Http\Requests\Api\V1\Driver\Concerns\ReadsDriverFix;
use Illuminate\Foundation\Http\FormRequest;

/** D8 and D10: arrived, optionally with where the phone is `{lat, lng, accuracy}`. */
class ArrivalRequest extends FormRequest
{
    use ReadsDriverFix;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->fixRules();
    }
}
