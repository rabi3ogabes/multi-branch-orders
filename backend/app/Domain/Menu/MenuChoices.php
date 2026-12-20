<?php

namespace App\Domain\Menu;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Identity\Enums\Role;
use App\Domain\Menu\Models\Category;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

/**
 * The menus an admin account can put categories in, for the admin's forms:
 * the shared menus of brands it manages, and the own menus of branches it
 * manages. Keys are "brand:3" or "branch:7".
 */
final class MenuChoices
{
    /** @return array<string, string> */
    public static function editable(?User $user): array
    {
        if ($user === null) {
            return [];
        }
        $options = [];
        foreach (Brand::query()->orderBy('sort')->get() as $brand) {
            if (Gate::forUser($user)->allows('update', $brand)) {
                $options['brand:'.$brand->id] = __('admin_access.menus.shared_option', ['brand' => $brand->localized('name')]);
            }
        }
        $branches = Branch::query()->with('brand')->where('menu_mode', BranchMenus::OWN)->orderBy('brand_id')->orderBy('id')->get();
        foreach ($branches as $branch) {
            if (Gate::forUser($user)->allows('update', $branch)) {
                $options['branch:'.$branch->id] = self::ownLabel($branch);
            }
        }

        return $options;
    }

    /**
     * brand_id and branch_id for a chosen menu, or null if the account can't use it.
     *
     * @return array{brand_id: int, branch_id: int|null}|null
     */
    public static function resolve(?User $user, string $key): ?array
    {
        if (! array_key_exists($key, self::editable($user))) {
            return null;
        }
        [$kind, $id] = explode(':', $key) + [1 => '0'];
        if ($kind === 'brand') {
            return ['brand_id' => (int) $id, 'branch_id' => null];
        }
        $branch = Branch::query()->find((int) $id);

        return $branch === null ? null : ['brand_id' => $branch->brand_id, 'branch_id' => $branch->id];
    }

    public static function keyOf(Category $category): string
    {
        return $category->branch_id === null ? 'brand:'.$category->brand_id : 'branch:'.$category->branch_id;
    }

    /** "Burger House · shared menu" or "Burger House · West Bay (own menu)". */
    public static function labelOf(Category $category): string
    {
        if ($category->branch_id !== null) {
            $branch = Branch::query()->withoutGlobalScopes()->with('brand')->find($category->branch_id);
            if ($branch !== null) {
                return self::ownLabel($branch);
            }
        }

        return __('admin_access.menus.shared_option', ['brand' => $category->brand->localized('name')]);
    }

    /**
     * A branch manager sees the shared menus and their own branches' menus,
     * never another branch's own menu.
     *
     * @param  Builder<covariant Model>  $query
     */
    public static function limit(Builder $query, ?User $user): void
    {
        if ($user === null || $user->hasAnyRole([Role::HqAdmin->value, Role::BrandManager->value])) {
            return;
        }
        $branchIds = $user->branches()->pluck('branches.id')->all();
        $query->where(fn (Builder $q) => $q->whereNull('branch_id')->orWhereIn('branch_id', $branchIds));
    }

    private static function ownLabel(Branch $branch): string
    {
        return __('admin_access.menus.own_option', ['brand' => $branch->brand->localized('name'), 'branch' => $branch->localized('name')]);
    }
}
