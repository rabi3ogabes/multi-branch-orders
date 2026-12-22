<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\StaffBranches;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Tracking\DriverCard;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\OrderResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The restaurant app's "All branches" board: the open orders of every branch
 * the staff member works at, oldest first, each with its branch.
 */
class StaffOrderController extends Controller
{
    /** What the board and the order sheet show, and whose branch it is. */
    private const RELATIONS = ['items.options', 'events', 'customer.user', 'branch'];

    private const LIMIT = 300;

    public function __invoke(Request $request, StaffBranches $staffBranches): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $branchIds = $staffBranches->for($user)->modelKeys();

        $orders = Order::query()
            ->whereIn('branch_id', $branchIds)
            ->whereIn('status', OrderStatus::active())
            ->with(self::RELATIONS)
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get();
        DriverCard::preload($orders);

        return OrderResource::collection($orders);
    }
}
