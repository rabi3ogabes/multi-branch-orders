<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branches\BranchControls;
use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\StaffBranches;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BranchControlRequest;
use App\Http\Resources\V1\StaffBranchResource;
use App\Models\User;

/**
 * Busy / pause / close for today / open, from the tablet.
 */
class BranchControlController extends Controller
{
    public function __invoke(BranchControlRequest $request, Branch $branch, BranchControls $controls, StaffBranches $staffBranches): StaffBranchResource
    {
        $this->authorize('operate', $branch);

        $action = (string) $request->validated('action');
        if ($action === BranchControls::CLOSE_TODAY) {
            $this->authorize('closeToday', $branch);
        }

        $minutes = $request->validated('minutes');
        $controls->apply($branch, $action, $minutes === null ? null : (int) $minutes);

        /** @var User $user */
        $user = $request->user();
        $branch->load('brand')->loadCount(StaffBranches::openOrders());

        return (new StaffBranchResource($branch))->as($staffBranches->roleAt($user, $branch));
    }
}
