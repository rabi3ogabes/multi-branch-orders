<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\StaffBranches;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\StaffBranchResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The restaurant app's branch picker.
 */
class StaffBranchController extends Controller
{
    public function __invoke(Request $request, StaffBranches $staffBranches): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $branches = $staffBranches->for($user);
        $roles = $staffBranches->roles($user, $branches);

        return StaffBranchResource::collection(
            $branches->map(fn (Branch $branch) => (new StaffBranchResource($branch))->as($roles[$branch->id])),
        );
    }
}
