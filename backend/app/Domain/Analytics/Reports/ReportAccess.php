<?php

namespace App\Domain\Analytics\Reports;

use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who may read which reports.
 *
 * - HQ admin: the whole company.
 * - Brand manager: their brands (brand_user) and all of those brands'
 *   branches.
 * - Branch manager: their branches (branch_user).
 * Anyone else (staff, drivers, customers, inactive users): nothing.
 *
 * Requested brands/branches are intersected with what the user may see, so
 * a hand-edited URL can never widen the scope.
 */
final class ReportAccess
{
    public static function canView(?User $user): bool
    {
        return $user !== null && $user->is_active && $user->company_id !== null
            && $user->hasAnyRole([Role::HqAdmin->value, Role::BrandManager->value, Role::BranchManager->value]);
    }

    /**
     * Brands and branches the user may report on.
     *
     * @return array{hq: bool, brands: list<int>, branches: list<int>}
     */
    public function allowed(User $user): array
    {
        if (! self::canView($user)) {
            return ['hq' => false, 'brands' => [], 'branches' => []];
        }

        $companyId = (int) $user->company_id;
        if ($user->hasRole(Role::HqAdmin->value)) {
            return [
                'hq' => true,
                'brands' => self::ints(DB::table('brands')->where('company_id', $companyId)->orderBy('id')->pluck('id')->all()),
                'branches' => self::ints(DB::table('branches')->where('company_id', $companyId)->orderBy('id')->pluck('id')->all()),
            ];
        }

        $brands = [];
        $branches = [];
        if ($user->hasRole(Role::BrandManager->value)) {
            $brands = self::ints(DB::table('brand_user')->join('brands', 'brands.id', '=', 'brand_user.brand_id')
                ->where('brand_user.user_id', $user->id)->where('brands.company_id', $companyId)->pluck('brands.id')->all());
            $branches = self::ints(DB::table('branches')->whereIn('brand_id', $brands)->pluck('id')->all());
        }
        if ($user->hasRole(Role::BranchManager->value)) {
            $own = self::ints(DB::table('branch_user')->join('branches', 'branches.id', '=', 'branch_user.branch_id')
                ->where('branch_user.user_id', $user->id)->where('branches.company_id', $companyId)->pluck('branches.id')->all());
            $branches = [...$branches, ...$own];
            $brands = [...$brands, ...self::ints(DB::table('branches')->whereIn('id', $own)->pluck('brand_id')->all())];
        }

        $brands = array_values(array_unique($brands));
        $branches = array_values(array_unique($branches));
        sort($brands);
        sort($branches);

        return ['hq' => false, 'brands' => $brands, 'branches' => $branches];
    }

    /**
     * The filter for this user and request: a brand and/or branch narrows
     * the scope when the user may see it; otherwise everything they may see.
     */
    public function filterFor(User $user, string $from, string $to, ?int $brandId = null, ?int $branchId = null): ReportFilter
    {
        $allowed = $this->allowed($user);
        $companyId = (int) $user->company_id;

        if ($branchId !== null && in_array($branchId, $allowed['branches'], true)) {
            return ReportFilter::forBranches($companyId, [$branchId], $from, $to);
        }

        if ($brandId !== null && in_array($brandId, $allowed['brands'], true)) {
            $brandBranches = self::ints(DB::table('branches')->where('brand_id', $brandId)->pluck('id')->all());
            $visible = array_values(array_intersect($brandBranches, $allowed['branches']));

            return count($visible) === count($brandBranches)
                ? ReportFilter::forBrands($companyId, [$brandId], $from, $to)
                : ReportFilter::forBranches($companyId, $visible, $from, $to);
        }

        if ($allowed['hq']) {
            return ReportFilter::forCompany($companyId, $from, $to);
        }

        // A brand manager sees whole brands; a branch manager only branches.
        $whole = $allowed['brands'] !== [] && count(self::ints(DB::table('branches')->whereIn('brand_id', $allowed['brands'])->pluck('id')->all())) === count($allowed['branches']);

        return $whole
            ? ReportFilter::forBrands($companyId, $allowed['brands'], $from, $to)
            : ReportFilter::forBranches($companyId, $allowed['branches'], $from, $to);
    }

    /**
     * @param  array<mixed>  $ids
     * @return list<int>
     */
    private static function ints(array $ids): array
    {
        return array_values(array_unique(array_map(static fn (mixed $id): int => (int) $id, $ids)));
    }
}
