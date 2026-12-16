<?php

namespace App\Http\Requests\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Finished orders between two local dates (inclusive), by outcome or code.
 */
class OrderHistoryRequest extends FormRequest
{
    public const MAX_DAYS = 92;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', 'string', 'in:delivered,cancelled,all'],
            'q' => ['nullable', 'string', 'max:12'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $from = $this->input('from');
            $to = $this->input('to');
            if ($validator->errors()->isNotEmpty() || ! is_string($from) || ! is_string($to)) {
                return;
            }

            $days = CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to));
            if ($days >= self::MAX_DAYS) {
                $validator->errors()->add('from', __('restaurant.errors.history_range', ['days' => self::MAX_DAYS]));
            }
        }];
    }
}
