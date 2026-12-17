<?php

namespace App\Domain\Identity;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Enums\Role;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The branches a staff member works at and their role at each, for the
 * restaurant app's branch picker.
 *
 * Roles, highest first: company_admin (HQ admin of the branch's company),
 * brand_manager (of the branch's brand), then the branch_user pivot role
 * (branch_manager | branch_staff).
 */
final class StaffBranches
{
    public const COMPANY_ADMIN = 'company_admin';

    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @return Collection<int, Branch>
     */
    public function for(User $user): Collection
    {
        $ids = $this->tenant->branchIds() ?? [];

        return Branch::withoutGlobalScopes()
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->with('brand')
            ->withCount(self::openOrders())
            ->orderBy('brand_id')->orderBy('name_en')
            ->get();
    }

    /**
     * `withCount` / `loadCount` argument for the `open_orders` attribute.
     *
     * @return array<string, \Closure>
     */
    public static function openOrders(): array
    {
        return ['orders as open_orders' => fn ($q) => $q->withoutGlobalScopes()->whereIn('status', OrderStatus::active())];
    }

    /**
     * @param  iterable<Branch>  $branches
     * @return array<int, string> branch id => role
     */
    public function roles(User $user, iterable $branches): array
    {
        $isHq = $user->hasRole(Role::HqAdmin->value);
        $managedBrands = $user->hasRole(Role::BrandManager->value)
            ? DB::table('brand_user')->where('user_id', $user->id)->pluck('brand_id')->map(fn ($id) => (int) $id)->all()
            : [];
        $pivot = DB::table('branch_user')->where('user_id', $user->id)->pluck('role', 'branch_id')->all();

        $roles = [];
        foreach ($branches as $branch) {
            $roles[$branch->id] = match (true) {
                $isHq && $user->company_id === $branch->company_id => self::COMPANY_ADMIN,
                in_array($branch->brand_id, $managedBrands, true) => Role::BrandManager->value,
                ($pivot[$branch->id] ?? null) === Role::BranchManager->value => Role::BranchManager->value,
                default => Role::BranchStaff->value,
            };
        }

        return $roles;
    }

    public function roleAt(User $user, Branch $branch): string
    {
        return $this->roles($user, [$branch])[$branch->id];
    }
}
