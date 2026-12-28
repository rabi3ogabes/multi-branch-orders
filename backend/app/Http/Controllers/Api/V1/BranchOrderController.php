<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Branches\Models\Branch;
use App\Domain\Orders\Enums\ActorType;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Domain\Orders\TransitionDenied;
use App\Domain\Tracking\DriverCard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\OrderHistoryRequest;
use App\Http\Requests\Api\V1\UpdateOrderStatusRequest;
use App\Http\Resources\V1\OrderResource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The branch side: the live order board, the buttons on it, and the
 * history of finished orders.
 */
class BranchOrderController extends Controller
{
    /** What the board and the order sheet show. */
    private const RELATIONS = ['items.options', 'events', 'customer.user'];

    private const PER_PAGE = 25;

    /** Open orders, oldest first: what the kitchen works through. */
    public function index(Request $request, Branch $branch): AnonymousResourceCollection
    {
        $this->authorize('operate', $branch);

        $orders = Order::query()
            ->where('branch_id', $branch->id)
            ->whereIn('status', OrderStatus::active())
            ->with(self::RELATIONS)
            ->orderBy('id')
            ->limit(200)
            ->get();
        DriverCard::preload($orders);

        return OrderResource::collection($orders);
    }

    /**
     * Finished orders, newest first, 25 a page. Dates are local to the
     * branch; without `from` the last 7 days up to `to` (default today).
     */
    public function history(OrderHistoryRequest $request, Branch $branch): AnonymousResourceCollection
    {
        $this->authorize('operate', $branch);

        $to = CarbonImmutable::createFromFormat('!Y-m-d', (string) ($request->validated('to') ?? CarbonImmutable::now($branch->timezone)->toDateString()), $branch->timezone);
        $from = is_string($request->validated('from'))
            ? CarbonImmutable::createFromFormat('!Y-m-d', $request->validated('from'), $branch->timezone)
            : null;
        $to = $to ?: CarbonImmutable::now($branch->timezone)->startOfDay();
        $from = $from ?: $to->subDays(6);

        $statuses = match ($request->validated('status') ?? 'all') {
            'delivered' => [OrderStatus::Delivered],
            'cancelled' => [OrderStatus::Rejected, OrderStatus::CancelledByCustomer, OrderStatus::CancelledByBranch, OrderStatus::FailedDelivery],
            default => array_values(array_filter(OrderStatus::cases(), fn (OrderStatus $s) => $s->isFinal())),
        };
        $code = strtoupper(trim((string) $request->validated('q')));

        $orders = Order::query()
            ->where('branch_id', $branch->id)
            ->whereIn('status', $statuses)
            ->where('created_at', '>=', $from->utc())
            ->where('created_at', '<', $to->addDay()->utc())
            ->when($code !== '', fn ($q) => $q->where('code', 'like', $code.'%'))
            ->with(self::RELATIONS)
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return OrderResource::collection($orders);
    }

    public function update(UpdateOrderStatusRequest $request, Order $order, OrderStateMachine $machine): OrderResource
    {
        $this->authorize('operate', $order);

        /** @var User $user */
        $user = $request->user();
        $reason = $request->validated('reason');
        $to = OrderStatus::from((string) $request->validated('status'));

        try {
            $machine->transition(
                $order,
                $to,
                Actor::staff($user),
                array_filter([
                    'reason' => $reason === null ? null : (string) $reason,
                    'prep_minutes' => $request->validated('prep_minutes') === null ? null : (int) $request->validated('prep_minutes'),
                ], fn ($value) => $value !== null),
            );
        } catch (TransitionDenied $e) {
            if ($e->from !== $to || ! $this->movedBy($user, $order, $to)) {
                throw $e;
            }
        }

        return new OrderResource($order->refresh()->load(self::RELATIONS));
    }

    /**
     * Whether this person already made this very change. The app sends a tap
     * again when the reply was lost on weak Wi-Fi: it gets the order, not a
     * conflict. A colleague who was a moment later still gets the conflict.
     */
    private function movedBy(User $user, Order $order, OrderStatus $to): bool
    {
        $last = OrderEvent::query()->where('order_id', $order->id)->where('type', 'status')->latest('id')->first();

        return $last !== null
            && $last->to_status === $to->value
            && $last->actor_type === ActorType::Staff
            && $last->actor_id === $user->id;
    }
}
