<?php

namespace App\Domain\Tenancy;

use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Support\Facades\DB;

/**
 * Which brands and branches the signed-in user may see.
 *
 * - HQ admin: every brand and branch of their company.
 * - Brand manager: their brands and all of those brands' branches.
 * - Branch manager / staff: their branches (and those branches' brands, read-only menu).
 * - Customers, drivers, guests, console and queue: not restricted here; what
 *   they may change is decided by policies.
 *
 * Returns null for "unrestricted". Lookups bypass Eloquent so they never
 * recurse into the scope they feed. Resolved once per user per request.
 */
final class TenantContext
{
    /** @var array{user: int, brands: list<int>|null, branches: list<int>|null}|null */
    private ?array $cache = null;

    private bool $bypassed = false;

    public function __construct(private readonly AuthFactory $auth) {}

    public function user(): ?User
    {
        $user = $this->auth->guard()->user();

        return $user instanceof User ? $user : null;
    }

    /** @return list<int>|null */
    public function brandIds(): ?array
    {
        return $this->resolve()['brands'];
    }

    /** @return list<int>|null */
    public function branchIds(): ?array
    {
        return $this->resolve()['branches'];
    }

    /**
     * Company-wide rows (drivers, their shifts and cash): a restricted staff
     * member sees their own company's only.
     *
     * @return list<int>|null
     */
    public function companyIds(): ?array
    {
        if ($this->brandIds() === null) {
            return null;
        }

        $companyId = $this->user()?->company_id;

        return $companyId === null ? [] : [$companyId];
    }

    public function isRestricted(): bool
    {
        return $this->brandIds() !== null;
    }

    public function canAccessBrand(int $brandId): bool
    {
        $ids = $this->brandIds();

        return $ids === null || in_array($brandId, $ids, true);
    }

    public function canAccessBranch(int $branchId): bool
    {
        $ids = $this->branchIds();

        return $ids === null || in_array($branchId, $ids, true);
    }

    /**
     * Run code that must see across tenants (system jobs, seeders).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function bypass(callable $callback): mixed
    {
        $previous = $this->bypassed;
        $this->bypassed = true;

        try {
            return $callback();
        } finally {
            $this->bypassed = $previous;
        }
    }

    public function forget(): void
    {
        $this->cache = null;
    }

    /**
     * @return array{brands: list<int>|null, branches: list<int>|null}
     */
    private function resolve(): array
    {
        $user = $this->bypassed ? null : $this->user();

        if ($user === null || $user->type !== UserType::Staff) {
            return ['brands' => null, 'branches' => null];
        }

        if ($this->cache !== null && $this->cache['user'] === $user->id) {
            return ['brands' => $this->cache['brands'], 'branches' => $this->cache['branches']];
        }

        $roles = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.model_type', $user->getMorphClass())
            ->where('model_has_roles.model_id', $user->id)
            ->pluck('roles.name')
            ->all();

        $brands = [];
        $branches = [];

        if (in_array(Role::HqAdmin->value, $roles, true) && $user->company_id !== null) {
            $brands = DB::table('brands')->where('company_id', $user->company_id)->pluck('id')->all();
            $branches = DB::table('branches')->where('company_id', $user->company_id)->pluck('id')->all();
        }

        if (in_array(Role::BrandManager->value, $roles, true)) {
            $managed = DB::table('brand_user')->where('user_id', $user->id)->pluck('brand_id')->all();
            $brands = [...$brands, ...$managed];
            $branches = [...$branches, ...DB::table('branches')->whereIn('brand_id', $managed)->pluck('id')->all()];
        }

        $assigned = DB::table('branch_user')->where('user_id', $user->id)->pluck('branch_id')->all();
        if ($assigned !== []) {
            $branches = [...$branches, ...$assigned];
            $brands = [...$brands, ...DB::table('branches')->whereIn('id', $assigned)->pluck('brand_id')->all()];
        }

        $brands = $this->ints($brands);
        $branches = $this->ints($branches);
        $this->cache = ['user' => $user->id, 'brands' => $brands, 'branches' => $branches];

        return ['brands' => $brands, 'branches' => $branches];
    }

    /**
     * @param  array<mixed>  $ids
     * @return list<int>
     */
    private function ints(array $ids): array
    {
        $ints = array_map(static fn (mixed $id): int => (int) $id, $ids);

        return array_values(array_unique($ints));
    }
}
