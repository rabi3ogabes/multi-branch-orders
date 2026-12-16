<?php

namespace App\Domain\Menu\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Menu\Support\FlushesMenuCache;
use App\Domain\Tenancy\BelongsToTenant;
use App\Domain\Tenancy\TenantOwned;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Where one branch differs from its brand menu for a product.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $product_id
 * @property int|null $price_override minor units
 * @property bool $is_available HQ: sold at this branch at all
 * @property bool $sold_out the kitchen marked it sold out with no end time
 * @property CarbonImmutable|null $out_of_stock_until
 * @property-read Branch $branch
 * @property-read Product $product
 */
class BranchProduct extends Model implements TenantOwned
{
    use BelongsToTenant;
    use FlushesMenuCache;

    protected $table = 'branch_product';

    protected $fillable = ['branch_id', 'product_id', 'price_override', 'is_available', 'sold_out', 'out_of_stock_until'];

    public static function tenantKey(): array
    {
        return ['branch_id', 'branch'];
    }

    public function menuBrandId(): ?int
    {
        $brandId = Branch::withoutGlobalScopes()->whereKey($this->branch_id)->value('brand_id');

        return $brandId === null ? null : (int) $brandId;
    }

    protected function casts(): array
    {
        return [
            'price_override' => 'integer',
            'is_available' => 'boolean',
            'sold_out' => 'boolean',
            'out_of_stock_until' => 'immutable_datetime',
        ];
    }

    /**
     * Sellable at $moment: not switched off, not sold out, and any temporary
     * out-of-stock has ended.
     */
    public function isSellableAt(CarbonInterface $moment): bool
    {
        return $this->is_available && $this->inStockAt($moment);
    }

    /** The kitchen has it: not sold out, and any timed out-of-stock has ended. */
    public function inStockAt(CarbonInterface $moment): bool
    {
        return ! $this->sold_out
            && ($this->out_of_stock_until === null || $this->out_of_stock_until->lessThanOrEqualTo($moment));
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
