<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateOrderStatusRequest;
use App\Http\Resources\V1\OrderResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The branch side: the live order board and the buttons on it.
 * (The restaurant app builds on these in Phase 3.)
 */
class BranchOrderController extends Controller
{
    /** Open orders, oldest first: what the kitchen works through. */
    public function index(Request $request, Branch $branch): AnonymousResourceCollection
    {
        $this->authorize('operate', $branch);

        $orders = Order::query()
            ->where('branch_id', $branch->id)
            ->whereIn('status', OrderStatus::active())
            ->with(['items.options'])
            ->orderBy('id')
            ->limit(200)
            ->get();

        return OrderResource::collection($orders);
    }

    public function update(UpdateOrderStatusRequest $request, Order $order, OrderStateMachine $machine): OrderResource
    {
        $this->authorize('operate', $order);

        /** @var User $user */
        $user = $request->user();
        $reason = $request->validated('reason');

        $machine->transition(
            $order,
            OrderStatus::from((string) $request->validated('status')),
            Actor::staff($user),
            $reason === null ? [] : ['reason' => (string) $reason],
        );

        return new OrderResource($order->refresh()->load(['items.options', 'events']));
    }
}
