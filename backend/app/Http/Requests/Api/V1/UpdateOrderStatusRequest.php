<?php

namespace App\Http\Requests\Api\V1;

use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The statuses a restaurant sets. Drivers move delivery statuses from their
 * own app (Phase 4); the system handles the rest.
 */
class UpdateOrderStatusRequest extends FormRequest
{
    /**
     * @return list<OrderStatus>
     */
    public static function staffStatuses(): array
    {
        return [
            OrderStatus::Accepted,
            OrderStatus::Rejected,
            OrderStatus::Preparing,
            OrderStatus::Ready,
            OrderStatus::Delivered,
            OrderStatus::CancelledByBranch,
        ];
    }

    /**
     * The restaurant app, and staff of the order's branch: checked before the
     * body is validated, so a 422 can't confirm that an order code exists.
     */
    public function authorize(): bool
    {
        $order = $this->route('order');

        $user = $this->user();

        return $user !== null && $user->tokenCan('app:restaurant')
            && $order instanceof Order && $user->can('operate', $order);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(array_map(fn (OrderStatus $s) => $s->value, self::staffStatuses()))],
            'reason' => ['required_if:status,rejected,cancelled_by_branch', 'nullable', 'string', 'max:40'],
            // The kitchen's own estimate when accepting; overrides the prediction.
            'prep_minutes' => ['nullable', 'integer', 'min:1', 'max:120', 'prohibited_unless:status,accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['status.in' => __('orders.errors.staff_status')];
    }
}
