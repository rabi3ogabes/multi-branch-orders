<?php

namespace App\Domain\Analytics\ControlTower;

use App\Domain\Analytics\ControlTower\Models\ControlTowerAlert;
use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who sees what on the control tower.
 *
 * - HQ admin: every branch, driver and alert of their company.
 * - Brand manager: the branches of their brands.
 * - Branch manager: their branches.
 * Resolved from the user's own roles and assignments (not the signed-in
 * user), mirroring TenantContext. Drivers are a company-wide pool, so
 * every viewer sees the company's drivers. Alerts about a driver (no
 * branch) are HQ-only.
 */
final class ControlTowerAccess
{
    public function canView(?User $user): bool
    {
        return $user instanceof User
            && $user->is_active
            && $user->company_id !== null
            && $user->hasAnyRole(Role::panelRoles());
    }

    public function scope(User $user): ControlTowerScope
    {
        $companyId = (int) $user->company_id;
        $branches = Branch::withoutGlobalScopes()->where('company_id', $companyId);

        if (! $user->isHqAdmin()) {
            $brands = $user->hasRole(Role::BrandManager->value)
                ? DB::table('brand_user')->where('user_id', $user->id)->pluck('brand_id')->all()
                : [];
            $assigned = DB::table('branch_user')->where('user_id', $user->id)->pluck('branch_id')->all();
            $branches->where(fn (Builder $q) => $q->whereIn('brand_id', $brands)->orWhereIn('id', $assigned));
        }

        /** @var list<int> $branchIds */
        $branchIds = $branches->orderBy('id')->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all();

        return new ControlTowerScope($companyId, $branchIds, $user->isHqAdmin());
    }

    /**
     * @return Builder<ControlTowerAlert>
     */
    public function alerts(User $user): Builder
    {
        $scope = $this->scope($user);
        $query = ControlTowerAlert::query()->where('company_id', $scope->companyId);

        if ($scope->companyWide) {
            return $query;
        }

        return $query->whereIn('branch_id', $scope->branchIds);
    }
}
