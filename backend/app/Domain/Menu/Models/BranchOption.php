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
 * Where one branch differs from its brand menu for a option.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $option_id
 * @property bool $is_available
 * @property CarbonImmutable|null $out_of_stock_until
 * @property-read Branch $branch
 * @property-read Option $option
 */
class BranchOption extends Model implements TenantOwned
{
    use BelongsToTenant;
    use FlushesMenuCache;

    protected $table = 'branch_option';

    protected $fillable = ['branch_id', 'option_id', 'is_available', 'out_of_stock_until'];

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
            'is_available' => 'boolean',
            'out_of_stock_until' => 'immutable_datetime',
        ];
    }

    /**
     * Sellable at $moment: not switched off, and any temporary out-of-stock has ended.
     */
    public function isSellableAt(CarbonInterface $moment): bool
    {
        return $this->is_available
            && ($this->out_of_stock_until === null || $this->out_of_stock_until->lessThanOrEqualTo($moment));
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Option, $this> */
    public function option(): BelongsTo
    {
        return $this->belongsTo(Option::class);
    }
}
