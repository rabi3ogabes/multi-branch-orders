<?php

namespace App\Domain\Orders;

use App\Domain\Branches\Models\Branch;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Coupons;
use App\Domain\Menu\Models\Option;
use App\Domain\Menu\Models\Product;
use App\Domain\Orders\Enums\ActorType;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Events\OrderAcceptanceEscalated;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Orders\Pricing\CartLine;
use App\Domain\Orders\Routing\RouteUnavailable;
use App\Domain\Orders\Routing\RoutingService;
use App\Domain\Orders\Support\Actor;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;

/**
 * Nobody pressed "accept". Runs every 10 seconds (orders:watch-acceptance).
 *
 * Timeline per order, from when it started ringing (settings per branch):
 *   60s  level 1: re-alarm the tablet, louder
 *   120s level 2: alert the branch manager (push + WhatsApp)
 *   180s reroute to the next-best sister branch, or cancel with an apology
 *        voucher when there is none (or rerouting is switched off)
 */
final class AcceptanceMonitor
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly OrderStateMachine $machine,
        private readonly RoutingService $routing,
        private readonly Coupons $coupons,
    ) {}

    /**
     * @return array{escalated: int, rerouted: int, cancelled: int}
     */
    public function sweep(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $tally = ['escalated' => 0, 'rerouted' => 0, 'cancelled' => 0];

        Order::withoutGlobalScopes()
            ->where('status', OrderStatus::PendingAcceptance)
            ->whereNotNull('pending_since')
            ->where('pending_since', '<=', $now->subSeconds(15))
            ->orderBy('pending_since')
            ->each(function (Order $order) use ($now, &$tally) {
                $outcome = $this->check($order, $now);
                if ($outcome !== null) {
                    $tally[$outcome]++;
                }
            });

        return $tally;
    }

    /**
     * @return 'escalated'|'rerouted'|'cancelled'|null
     */
    public function check(Order $order, CarbonImmutable $now): ?string
    {
        $branch = Branch::withoutGlobalScopes()->findOrFail($order->branch_id);
        $scope = $branch->settingScope();
        $waited = (int) $order->pending_since?->diffInSeconds($now);

        $realarm = (int) $this->settings->get('order.acceptance_timeout_seconds', $scope, 60);
        $manager = (int) $this->settings->get('order.escalate_manager_after_seconds', $scope, 120);
        $giveUp = (int) $this->settings->get('order.reroute_after_seconds', $scope, 180);

        if ($waited >= $giveUp) {
            return $this->giveUp($order, $branch);
        }

        if ($waited >= $manager && $order->escalation_level < OrderAcceptanceEscalated::MANAGER) {
            $this->machine->escalate($order, OrderAcceptanceEscalated::MANAGER, $waited);

            return 'escalated';
        }

        if ($waited >= $realarm && $order->escalation_level < OrderAcceptanceEscalated::REALARM) {
            $this->machine->escalate($order, OrderAcceptanceEscalated::REALARM, $waited);

            return 'escalated';
        }

        return null;
    }

    /**
     * @return 'rerouted'|'cancelled'
     */
    private function giveUp(Order $order, Branch $branch): string
    {
        $scope = $branch->settingScope();

        if ($order->type === OrderType::Delivery && (bool) $this->settings->get('order.reroute_unaccepted', $scope, true)) {
            try {
                $quote = $this->routing->forDelivery(
                    $order->brand_id,
                    (float) $order->delivery_lat,
                    (float) $order->delivery_lng,
                    $this->lines($order),
                    Customer::query()->find($order->customer_id),
                    CarbonImmutable::now(),
                    $this->triedBranchIds($order),
                );

                $this->machine->reroute($order, $quote->branch, $quote->prepMinutes, $quote->etaMinutes, Actor::system());

                return 'rerouted';
            } catch (RouteUnavailable) {
                // Nobody else can take it: fall through to the apology.
            }
        }

        $this->machine->transition($order, OrderStatus::CancelledByBranch, Actor::system(), ['reason' => 'not_accepted']);

        $percent = (int) $this->settings->get('order.apology_coupon_percent', $scope, 15);
        if ($percent > 0) {
            $coupon = $this->coupons->issueApology($order, $percent, (int) $this->settings->get('order.apology_coupon_days', $scope, 30));
            OrderEvent::query()->create([
                'order_id' => $order->id,
                'type' => 'apology',
                'from_status' => OrderStatus::CancelledByBranch->value,
                'to_status' => OrderStatus::CancelledByBranch->value,
                'actor_type' => ActorType::System,
                'meta' => ['coupon_code' => $coupon->code, 'percent' => $percent],
                'created_at' => CarbonImmutable::now(),
            ]);
        }

        return 'cancelled';
    }

    /**
     * The original cart, rebuilt from the order's snapshot so the routing
     * service can check stock at sister branches. Prices stay as charged.
     *
     * @return list<CartLine>
     */
    private function lines(Order $order): array
    {
        $items = OrderItem::query()->with('options')->where('order_id', $order->id)->get();
        $products = Product::withoutGlobalScopes()->whereIn('id', $items->pluck('product_id')->filter())->get()->keyBy('id');
        $options = Option::query()->with('group')->whereIn('id', $items->flatMap->options->pluck('option_id')->filter())->get()->keyBy('id');

        $lines = [];
        foreach ($items as $item) {
            $product = $products->get((int) $item->product_id);
            if ($product === null) {
                continue;
            }
            $chosen = array_values($item->options->map(fn ($o) => $options->get((int) $o->option_id))->filter()->all());
            $lines[] = new CartLine($product, $item->quantity, $chosen, $item->notes);
        }

        return $lines;
    }

    /**
     * @return list<int>
     */
    private function triedBranchIds(Order $order): array
    {
        $tried = [$order->branch_id, $order->original_branch_id];

        OrderEvent::query()
            ->where('order_id', $order->id)
            ->where('type', 'rerouted')
            ->pluck('meta')
            ->each(function ($meta) use (&$tried) {
                if (is_array($meta) && isset($meta['from_branch_id'])) {
                    $tried[] = (int) $meta['from_branch_id'];
                }
            });

        return array_values(array_unique($tried));
    }
}
