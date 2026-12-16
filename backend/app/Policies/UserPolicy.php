<?php

namespace App\Policies;

use App\Domain\Identity\Enums\UserType;
use App\Models\User;
use App\Policies\Concerns\AuthorizesTenant;

/**
 * Only HQ manages staff accounts and roles. Everyone may view themselves.
 */
class UserPolicy
{
    use AuthorizesTenant;

    public function viewAny(User $user): bool
    {
        return $this->isHq($user);
    }

    public function view(User $user, User $model): bool
    {
        return $user->is($model) || ($this->isHq($user) && $this->sameCompany($user, $model));
    }

    public function create(User $user): bool
    {
        return $this->isHq($user);
    }

    public function update(User $user, User $model): bool
    {
        return $this->isHq($user) && $this->sameCompany($user, $model);
    }

    public function delete(User $user, User $model): bool
    {
        return $this->isHq($user) && ! $user->is($model) && $this->sameCompany($user, $model);
    }

    private function sameCompany(User $user, User $model): bool
    {
        // Customers and drivers are company-wide; staff must share the company.
        return $model->type !== UserType::Staff || $model->company_id === $user->company_id;
    }
}
