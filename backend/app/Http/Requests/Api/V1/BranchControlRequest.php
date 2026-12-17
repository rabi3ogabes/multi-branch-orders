<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Branches\BranchControls;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Busy (10/20/30 extra minutes), pause (15/30/60 minutes), close for today, open.
 */
class BranchControlRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $minutes = match ($this->input('action')) {
            BranchControls::BUSY => ['required', 'integer', Rule::in(BranchControls::BUSY_MINUTES)],
            BranchControls::PAUSE => ['required', 'integer', Rule::in(BranchControls::PAUSE_MINUTES)],
            default => ['prohibited'],
        };

        return [
            'action' => ['required', 'string', Rule::in([BranchControls::BUSY, BranchControls::PAUSE, BranchControls::CLOSE_TODAY, BranchControls::OPEN])],
            'minutes' => $minutes,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $key = $this->input('action') === BranchControls::PAUSE ? 'pause_minutes' : 'busy_minutes';

        return [
            'minutes.required' => __('restaurant.errors.'.$key),
            'minutes.integer' => __('restaurant.errors.'.$key),
            'minutes.in' => __('restaurant.errors.'.$key),
        ];
    }
}
