<?php

namespace App\Policies;

use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Models\User;
use App\Policies\Concerns\AuthorizesTenant;

/**
 * Brand menu (categories, products and their options) is edited by HQ and
 * the brand's managers. Branches change only their own overrides.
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
        return $this->isHq($user) || $user->hasRole('brand_manager');
    }

    public function update(User $user, Category|Product $item): bool
    {
        return $this->managesBrand($user, $item->brand_id);
    }

    public function delete(User $user, Category|Product $item): bool
    {
        return $this->managesBrand($user, $item->brand_id);
    }
}
