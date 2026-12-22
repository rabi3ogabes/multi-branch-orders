<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branches\Models\Branch;
use App\Domain\Dispatch\DriverRoster;
use App\Domain\Dispatch\TripFlow;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Orders\Models\Order;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AssignDriverRequest;
use App\Http\Resources\V1\OrderResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * The branch picks a driver by hand: who is online and what each one is
 * carrying now, then hand an order to one of them.
 */
class BranchDriverController extends Controller
{
    public function index(Branch $branch): JsonResponse
    {
        $this->authorize('operate', $branch);

        $rows = array_map(fn (array $row) => [
            'id' => $row['driver']->id,
            'name' => $row['driver']->user->name,
            'phone' => $row['driver']->user->phone,
            'vehicle' => $row['driver']->vehicle->value,
            'status' => $row['driver']->status->value,
            'distance_km' => $row['km'],
            'active_orders' => $row['active_orders'],
            'live' => $row['live'],
            'last_seen_at' => $row['driver']->last_seen_at?->toIso8601ZuluString(),
            'here' => $row['here'],
            'assignable' => $row['assignable'],
            'busy' => $row['busy'],
        ], DriverRoster::forBranch($branch));

        return response()->json(['data' => $rows]);
    }

    public function assign(AssignDriverRequest $request, Order $order, TripFlow $flow): OrderResource
    {
        $this->authorize('operate', $order);
        /** @var User $user */
        $user = $request->user();

        $driver = Driver::withoutGlobalScopes()
            ->where('company_id', $order->company_id)
            ->findOrFail((int) $request->validated('driver_id'));

        $flow->assignOrder($order, $driver, $user);

        return new OrderResource($order->refresh()->load(['items.options', 'events', 'customer.user']));
    }
}
