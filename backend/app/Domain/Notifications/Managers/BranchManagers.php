<?php

namespace App\Domain\Notifications\Managers;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who hears about a branch's trouble: its branch managers; a branch
 * without one falls back to the managers of its brand. Inactive accounts
 * are left out. Anomaly alerts also reach a brand's managers and the
 * company's HQ admins.
 */
final class BranchManagers
{
    /**
     * @return Collection<int, User>
     */
    public function for(Branch $branch): Collection
    {
        $ids = DB::table('branch_user')
            ->where('branch_id', $branch->id)
            ->where('role', Role::BranchManager->value)
            ->pluck('user_id');

        if ($ids->isEmpty()) {
            $ids = DB::table('brand_user')->where('brand_id', $branch->brand_id)->pluck('user_id');
        }

        return User::query()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
    }

    /**
     * The active managers of a brand (brand_user).
     *
     * @return Collection<int, User>
     */
    public function ofBrand(int $brandId): Collection
    {
        return User::query()
            ->whereIn('id', DB::table('brand_user')->where('brand_id', $brandId)->pluck('user_id'))
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
    }

    /**
     * The active HQ admins of a company.
     *
     * @return Collection<int, User>
     */
    public function hq(int $companyId): Collection
    {
        $ids = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->where('roles.name', Role::HqAdmin->value)
            ->pluck('model_has_roles.model_id');

        return User::query()
            ->whereIn('id', $ids)
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
    }
}
