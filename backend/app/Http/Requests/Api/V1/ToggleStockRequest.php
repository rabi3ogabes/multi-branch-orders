<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Menu\BranchStock;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `{type: product|option, id, available, until?: tomorrow|manual}`.
 * `until` only applies when switching off; it defaults to manual.
 */
class ToggleStockRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in([BranchStock::PRODUCT, BranchStock::OPTION])],
            'id' => ['required', 'integer', 'min:1'],
            'available' => ['required', 'boolean'],
            'until' => ['nullable', 'string', Rule::in([BranchStock::UNTIL_TOMORROW, BranchStock::UNTIL_MANUAL])],
        ];
    }
}
