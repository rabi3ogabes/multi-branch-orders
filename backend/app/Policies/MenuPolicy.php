<?php

namespace App\Policies;

use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Models\User;
use App\Policies\Concerns\AuthorizesTenant;

/**
 * The brand's shared menu (categories, products and their options) is edited
 * by HQ and the brand's managers; branches on it change only their own
 * overrides. A branch's own menu is also edited by its branch manager.
 */
class MenuPolicy
{
    use AuthorizesTenant;

    public function viewAny(User $user): bool
    {
        return $this->isPanelUser($user);
    }

    public function view(User $user, Category|Product $item): bool
    {
        return $this->tenant()->canAccessBrand($item->brand_id);
    }

    public function create(User $user): bool
    {
        return $this->isHq($user) || $user->hasRole('brand_manager') || $user->hasRole('branch_manager');
    }

    public function update(User $user, Category|Product $item): bool
    {
        return $this->edits($user, $item);
    }

    public function delete(User $user, Category|Product $item): bool
    {
        return $this->edits($user, $item);
    }

    private function edits(User $user, Category|Product $item): bool
    {
        return $item->branch_id === null
            ? $this->managesBrand($user, $item->brand_id)
            : $this->managesBranch($user, $item->branch_id, $item->brand_id);
    }
}
