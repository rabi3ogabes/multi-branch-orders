<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The customer's cart for one brand as the app last saved it
 * (PUT /api/v1/me/cart), for the abandoned-cart reminder. One per customer
 * and brand; placing an order for the brand removes it.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $company_id
 * @property int $brand_id
 * @property int|null $branch_id
 * @property list<array{product_id: int, quantity: int, option_ids: list<int>}> $items
 * @property int $subtotal
 * @property string $currency
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Customer $customer
 * @property-read Brand $brand
 * @property-read Branch|null $branch
 */
class CartSnapshot extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'items' => 'array',
            'subtotal' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** Units in the cart. */
    public function units(): int
    {
        return array_sum(array_map(fn (array $item) => (int) $item['quantity'], $this->items));
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
