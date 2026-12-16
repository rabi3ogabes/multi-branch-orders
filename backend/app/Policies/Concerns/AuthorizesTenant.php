<?php

namespace App\Policies\Concerns;

use App\Domain\Identity\Enums\Role;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;

/**
 * Shared checks: who manages which brand or branch.
 * Visibility (which rows are listed) is TenantScope's job; these decide
 * who may change what.
 */
trait AuthorizesTenant
{
    protected function tenant(): TenantContext
    {
        return app(TenantContext::class);
    }

    protected function isHq(User $user): bool
    {
        return $user->hasRole(Role::HqAdmin->value);
    }

    protected function managesBrand(User $user, int $brandId): bool
    {
        if ($this->isHq($user)) {
            return $this->tenant()->canAccessBrand($brandId);
        }

        return $user->hasRole(Role::BrandManager->value)
            && $user->managedBrands()->whereKey($brandId)->exists();
    }

    protected function managesBranch(User $user, int $branchId, int $brandId): bool
    {
        if ($this->managesBrand($user, $brandId)) {
            return true;
        }

        return $user->hasRole(Role::BranchManager->value)
            && $user->branches()->whereKey($branchId)->wherePivot('role', Role::BranchManager->value)->exists();
    }

    protected function worksAtBranch(User $user, int $branchId, int $brandId): bool
    {
        return $this->managesBranch($user, $branchId, $brandId)
            || $user->branches()->whereKey($branchId)->exists();
    }

    protected function isPanelUser(User $user): bool
    {
        return $user->hasAnyRole(Role::panelRoles());
    }
}
