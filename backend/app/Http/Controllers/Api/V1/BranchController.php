<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branches\Models\Branch;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\BranchResource;

class BranchController extends Controller
{
    public function show(Branch $branch): BranchResource
    {
        abort_unless($branch->is_active, 404);

        return (new BranchResource($branch->load(['brand', 'hourExceptions'])))->withZone();
    }
}
