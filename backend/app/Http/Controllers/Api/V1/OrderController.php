<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Customers\Models\Customer;
use App\Domain\Orders\Checkout;
use App\Domain\Orders\DriveThru\CheckIns;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderStateMachine;
use App\Domain\Orders\Support\Actor;
use App\Domain\Tracking\DriverCard;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CheckoutRequest;
use App\Http\Resources\V1\OrderResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * The customer's orders: place, follow, cancel.
 */
class OrderController extends Controller
{
    /** Newest first; `?active=1` for the "on its way" strip. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $customer = Customer::for($this->user($request));

        $orders = Order::query()
            ->where('customer_id', $customer->id)
            ->when($request->boolean('active'), fn ($q) => $q->whereIn('status', OrderStatus::active()))
            ->with(['brand', 'branch', 'items.options', 'rating', 'loyaltyEntries'])
            ->latest('id')
            ->paginate(20);
        DriverCard::preload($orders->getCollection());

        return OrderResource::collection($orders->through(fn (Order $o) => (new OrderResource($o))->forCustomer()));
    }

    public function store(CheckoutRequest $request, Checkout $checkout): JsonResponse
    {
        $input = $request->validated();
        $key = (string) $input['idempotency_key'];
        unset($input['idempotency_key']);

        ['order' => $order, 'replayed' => $replayed] = $checkout->place($input, $this->user($request), $key);

        $order->load(['brand', 'branch', 'items.options', 'events']);

        return (new OrderResource($order))->forCustomer()
            ->response()
            ->setStatusCode($replayed ? 200 : 201)
            ->header('Idempotent-Replayed', $replayed ? 'true' : 'false');
    }

    public function show(Request $request, Order $order): OrderResource
    {
        $this->authorize('view', $order);

        $order->load(['brand', 'branch', 'items.options', 'events', 'customer.user', 'rating', 'loyaltyEntries']);
        $resource = new OrderResource($order);

        return $order->customer()->where('user_id', $this->user($request)->id)->exists()
            ? $resource->forCustomer()
            : $resource;
    }

    /** Until the branch accepts, the customer can cancel on their own. */
    public function cancel(Request $request, Order $order, OrderStateMachine $machine): OrderResource
    {
        $this->authorize('cancel', $order);

        if (! $machine->canTransition($order, OrderStatus::CancelledByCustomer)) {
            throw new ConflictHttpException(__('orders.errors.cannot_cancel'));
        }

        $machine->transition($order, OrderStatus::CancelledByCustomer, Actor::customer($this->user($request)), [
            'reason' => (string) $request->input('reason', 'changed_mind'),
        ]);

        return (new OrderResource($order->refresh()->load(['brand', 'branch', 'items.options', 'events'])))->forCustomer();
    }

    /** Drive-thru: the customer set off, so the kitchen can time the bag. */
    public function onTheWay(Request $request, Order $order, CheckIns $checkIns): OrderResource
    {
        $this->authorize('checkIn', $order);

        return $this->present($checkIns->onTheWay($order));
    }

    /** Drive-thru: the customer is at the branch, in this lane. */
    public function arrived(Request $request, Order $order, CheckIns $checkIns): OrderResource
    {
        $this->authorize('checkIn', $order);
        $lane = $request->validate(['lane' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:20']])['lane'] ?? null;

        return $this->present($checkIns->arrived($order, $lane === null ? null : (int) $lane));
    }

    /** Drive-thru: the customer's location while they drive over, when they share it. */
    public function located(Request $request, Order $order, CheckIns $checkIns): OrderResource
    {
        $this->authorize('checkIn', $order);
        $point = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        return $this->present($checkIns->located($order, (float) $point['lat'], (float) $point['lng']));
    }

    private function present(Order $order): OrderResource
    {
        return (new OrderResource($order->refresh()->load(['brand', 'branch', 'items.options', 'events'])))->forCustomer();
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
