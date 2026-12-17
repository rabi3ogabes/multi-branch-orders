<?php

namespace App\Domain\Marketing\Models;

use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Segments\Segment;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A customer's nightly RFM snapshot within one company (marketing:segments).
 *
 * @property int $id
 * @property int $customer_id
 * @property int $company_id
 * @property int $orders_total delivered orders, ever
 * @property CarbonImmutable|null $first_order_at
 * @property CarbonImmutable|null $last_order_at
 * @property int $recency_days
 * @property int $frequency_90d
 * @property int $monetary_90d_minor
 * @property int $r_score 1–5
 * @property int $f_score 1–5
 * @property int $m_score 1–5
 * @property Segment $rfm_segment
 * @property list<int>|null $brand_ids
 * @property int $brand_count
 * @property array<string, int>|null $orders_by_brand
 * @property int|null $favorite_brand_id
 * @property int|null $favorite_category_id
 * @property int|null $home_branch_id
 * @property CarbonImmutable $computed_at
 * @property-read Customer $customer
 */
class CustomerStat extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'orders_total' => 'integer',
            'first_order_at' => 'immutable_datetime',
            'last_order_at' => 'immutable_datetime',
            'recency_days' => 'integer',
            'frequency_90d' => 'integer',
            'monetary_90d_minor' => 'integer',
            'r_score' => 'integer',
            'f_score' => 'integer',
            'm_score' => 'integer',
            'rfm_segment' => Segment::class,
            'brand_ids' => 'array',
            'brand_count' => 'integer',
            'orders_by_brand' => 'array',
            'computed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
