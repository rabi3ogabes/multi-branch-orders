<?php

namespace App\Policies;

use App\Domain\Branches\Models\Branch;
use App\Models\User;
use App\Policies\Concerns\AuthorizesTenant;
use Illuminate\Auth\Access\Response;

class BranchPolicy
{
    use AuthorizesTenant;

    public function viewAny(User $user): bool
    {
        return $this->isPanelUser($user);
    }

    public function view(User $user, Branch $branch): bool
    {
        return $this->tenant()->canAccessBranch($branch->id)
            && $this->worksAtBranch($user, $branch->id, $branch->brand_id);
    }

    /** Brand managers open branches for their own brands. */
    public function create(User $user): bool
    {
        return $this->isHq($user) || $user->hasRole('brand_manager');
    }

    /** Hours, status, pause, zone, auto-accept. */
    public function update(User $user, Branch $branch): bool
    {
        return $this->managesBranch($user, $branch->id, $branch->brand_id);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return $this->managesBrand($user, $branch->brand_id);
    }

    /** Pause / busy / out-of-stock from the restaurant app: any staff of the branch. */
    public function operate(User $user, Branch $branch): bool
    {
        return $this->worksAtBranch($user, $branch->id, $branch->brand_id);
    }

    /** Close for the rest of the day: branch managers and above only. */
    public function closeToday(User $user, Branch $branch): Response
    {
        return $this->managesBranch($user, $branch->id, $branch->brand_id)
            ? Response::allow()
            : Response::deny(__('restaurant.errors.close_today_managers'));
    }
}
