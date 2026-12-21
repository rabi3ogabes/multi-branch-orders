<?php

namespace App\Http\Resources\V1;

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user. Customers also get their profile settings and
 * counters (push_opt_in, wa_opt_in, birthday, orders_count,
 * delivered_orders, points, referral_code); other users never have them.
 * The app nudges a customer without a birthday to add one (a treat on the
 * day), first after a delivered order.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'type' => $this->type->value,
            'locale' => $this->locale,
            'roles' => $this->getRoleNames()->values(),
            'branches' => $this->whenLoaded('branches', fn () => $this->branches->map(fn ($branch) => [
                'id' => $branch->id,
                'brand_id' => $branch->brand_id,
                'name' => $branch->localized('name'),
                'role' => $branch->pivot?->getAttribute('role'),
            ])->values()),
            ...($this->type === UserType::Customer ? $this->customerProfile() : []),
        ];
    }

    /**
     * @return array{push_opt_in: bool, wa_opt_in: bool, birthday: string|null, orders_count: int, delivered_orders: int, points: int, referral_code: string}
     */
    private function customerProfile(): array
    {
        $customer = Customer::for($this->resource);

        return [
            'push_opt_in' => $customer->push_opt_in,
            'wa_opt_in' => $customer->wa_opt_in,
            'birthday' => $customer->birthday?->format('Y-m-d'),
            'orders_count' => $customer->orders_count,
            'delivered_orders' => Order::withoutGlobalScopes()->where('customer_id', $customer->id)->whereNotNull('delivered_at')->count(),
            'points' => $customer->points,
            'referral_code' => $customer->referral_code,
        ];
    }
}
