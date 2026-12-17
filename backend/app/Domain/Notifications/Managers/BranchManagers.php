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
 * are left out.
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
}
