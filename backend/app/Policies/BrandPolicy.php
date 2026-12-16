<?php

namespace App\Policies;

use App\Domain\Branches\Models\Brand;
use App\Models\User;
use App\Policies\Concerns\AuthorizesTenant;

class BrandPolicy
{
    use AuthorizesTenant;

    public function viewAny(User $user): bool
    {
        return $this->isPanelUser($user);
    }

    public function view(User $user, Brand $brand): bool
    {
        return $this->isPanelUser($user) && $this->tenant()->canAccessBrand($brand->id);
    }

    public function create(User $user): bool
    {
        return $this->isHq($user);
    }

    public function update(User $user, Brand $brand): bool
    {
        return $this->managesBrand($user, $brand->id);
    }

    public function delete(User $user, Brand $brand): bool
    {
        return $this->isHq($user) && $this->tenant()->canAccessBrand($brand->id);
    }
}
