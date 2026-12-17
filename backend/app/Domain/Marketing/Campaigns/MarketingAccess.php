<?php

namespace App\Domain\Marketing\Campaigns;

use App\Domain\Identity\Enums\Role;
use App\Domain\Marketing\Models\Broadcast;
use App\Domain\Marketing\Models\Campaign;
use App\Domain\Marketing\Models\CampaignMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who sees which marketing rows in the admin.
 *
 * - HQ admin: everything of their company.
 * - Brand manager: the company defaults (read-only) and their own brands'
 *   campaigns, broadcasts and results.
 * - Branch managers and staff: nothing; marketing is run by HQ and brands.
 */
final class MarketingAccess
{
    public static function canUse(?User $user): bool
    {
        return $user !== null && $user->company_id !== null
            && $user->hasAnyRole([Role::HqAdmin->value, Role::BrandManager->value]);
    }

    public static function isHq(User $user): bool
    {
        return $user->hasRole(Role::HqAdmin->value);
    }

    /**
     * Brands this user may run marketing for; null = every brand of the company.
     *
     * @return list<int>|null
     */
    public static function brandIds(User $user): ?array
    {
        if (self::isHq($user)) {
            return null;
        }

        /** @var list<int> */
        return $user->managedBrands()->where('brands.company_id', $user->company_id)->pluck('brands.id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** May this user change a row that belongs to this brand (null = company-wide)? */
    public static function canManage(User $user, int $companyId, ?int $brandId): bool
    {
        if (! self::canUse($user) || $user->company_id !== $companyId) {
            return false;
        }

        $brands = self::brandIds($user);

        return $brands === null || ($brandId !== null && in_array($brandId, $brands, true));
    }

    /** May this user see a row of this brand (brand managers also see company defaults)? */
    public static function canSee(User $user, int $companyId, ?int $brandId, bool $companyRowsVisible): bool
    {
        if (! self::canUse($user) || $user->company_id !== $companyId) {
            return false;
        }

        $brands = self::brandIds($user);

        return $brands === null || ($brandId === null ? $companyRowsVisible : in_array($brandId, $brands, true));
    }

    /**
     * @template TModel of Campaign|Broadcast|CampaignMessage
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function scope(Builder $query, ?User $user, bool $companyRowsVisible): Builder
    {
        if (! self::canUse($user)) {
            return $query->whereRaw('1 = 0');
        }

        /** @var User $user */
        $table = $query->getModel()->getTable();
        $query->where($table.'.company_id', $user->company_id);
        $brands = self::brandIds($user);

        if ($brands !== null) {
            $query->where(fn (Builder $q) => $q
                ->whereIn($table.'.brand_id', $brands === [] ? [0] : $brands)
                ->when($companyRowsVisible, fn (Builder $q) => $q->orWhereNull($table.'.brand_id')));
        }

        return $query;
    }
}
