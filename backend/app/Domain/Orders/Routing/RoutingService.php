<?php

namespace App\Domain\Orders\Routing;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\ZoneService;
use App\Domain\Customers\Models\Customer;
use App\Domain\Menu\BranchMenus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Pricing\CartLine;
use App\Domain\Orders\Pricing\CartPricer;
use App\Domain\Orders\Pricing\DeliveryFee;
use App\Domain\Orders\Support\BranchLoad;
use App\Domain\Orders\Support\PrepTimePredictor;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;

/**
 * Smart routing: which branch of a brand should cook this order.
 *
 * Candidates are the brand's branches whose zone covers the address. A
 * candidate must be open (hours and status), not over its hard load limit,
 * and able to sell every item. The rest are scored, lowest wins:
 *
 *   score = w_distance·km + w_load·load_ratio + w_prep·predicted_prep − w_preferred·(customer's usual branch)
 *
 * Weights are settings (`routing.*`), so HQ can tune them per brand.
 */
final class RoutingService
{
    public function __construct(
        private readonly ZoneService $zones,
        private readonly CartPricer $pricer,
        private readonly PrepTimePredictor $prep,
        private readonly BranchLoad $load,
        private readonly DeliveryFee $fees,
        private readonly SettingsService $settings,
    ) {}

    /**
     * The branch the customer picked themselves ($chosenBranchId, from
     * "Change branch") cooks the order when it delivers to the address and
     * can take it now; otherwise the best score wins, as without a choice.
     *
     * @param  list<CartLine>  $lines
     * @param  list<int>  $excludeBranchIds  branches already tried (rerouting)
     *
     * @throws RouteUnavailable
     */
    public function forDelivery(
        int $brandId,
        float $lat,
        float $lng,
        array $lines,
        ?Customer $customer = null,
        ?CarbonImmutable $now = null,
        array $excludeBranchIds = [],
        ?int $chosenBranchId = null,
    ): Quote {
        $now ??= CarbonImmutable::now();
        $candidates = $this->zones->branchesCovering($lat, $lng, $brandId)
            ->reject(fn (array $c) => in_array($c['branch']->id, $excludeBranchIds, true))
            ->values();

        if ($candidates->isEmpty()) {
            throw new RouteUnavailable('outside_zone', __('orders.unavailable.outside_zone'));
        }

        $preferredId = $customer === null ? null : $this->preferredBranchId($customer, $brandId);

        $quotes = [];
        $failures = [];
        foreach ($candidates as ['branch' => $branch, 'distance_km' => $km]) {
            $result = $this->evaluate($branch, OrderType::Delivery, $lines, $now, $km, $branch->id === $preferredId);
            if ($result instanceof Quote) {
                $quotes[] = $result;
            } else {
                $failures[] = $result;
            }
        }

        if ($quotes === []) {
            throw $this->explain($failures);
        }

        foreach ($quotes as $quote) {
            if ($quote->branch->id === $chosenBranchId) {
                return $quote;
            }
        }

        usort($quotes, fn (Quote $a, Quote $b) => $a->score <=> $b->score);

        return $quotes[0];
    }

    /**
     * Pickup or drive-thru: the customer chose the branch.
     *
     * @param  list<CartLine>  $lines
     *
     * @throws RouteUnavailable
     */
    public function forPickup(Branch $branch, array $lines, ?CarbonImmutable $now = null, OrderType $type = OrderType::Pickup): Quote
    {
        $result = $this->evaluate($branch, $type, $lines, $now ?? CarbonImmutable::now(), null, false);

        if ($result instanceof RouteUnavailable) {
            throw $result;
        }

        return $result;
    }

    /**
     * @param  list<CartLine>  $lines
     */
    private function evaluate(Branch $branch, OrderType $type, array $lines, CarbonImmutable $now, ?float $km, bool $preferred): Quote|RouteUnavailable
    {
        if (! $branch->is_active) {
            return new RouteUnavailable('branch_inactive', __('orders.unavailable.branch_inactive'));
        }

        $status = $branch->effectiveStatus($now);
        if ($status === BranchStatus::Paused) {
            return new RouteUnavailable('paused', __('orders.unavailable.paused', ['time' => $this->clock($branch, $branch->paused_until)]), $branch->paused_until);
        }

        if ($status === BranchStatus::Closed || ! $branch->hours()->isOpenAt($now)) {
            $opens = $status === BranchStatus::Closed ? $branch->paused_until : $branch->hours()->nextOpening($now);

            return $opens === null
                ? new RouteUnavailable('closed', __('orders.unavailable.closed_today'))
                : new RouteUnavailable('closed', __('orders.unavailable.closed', ['time' => $this->clock($branch, $opens)]), $opens);
        }

        $scope = $branch->settingScope();
        $ratio = $this->load->ratio($branch);
        $pauseAt = (int) $this->settings->get('order.pause_at_percent', $scope, 150) / 100;
        if ($ratio >= $pauseAt) {
            return new RouteUnavailable('overloaded', __('orders.unavailable.overloaded'));
        }

        $cart = $this->pricer->priceAt($branch, $lines, $now, $type);
        if (! $cart->isAvailable()) {
            // A dish kept to some order types never comes back by waiting: say what it is for.
            $kept = self::keptToOtherTypes($lines, $type);
            if ($kept !== []) {
                return new RouteUnavailable('items', implode(' ', $kept), null, array_map(strval(...), array_keys($kept)));
            }

            $names = $cart->unavailableNames();

            return new RouteUnavailable('items', __('orders.unavailable.items', ['items' => implode('، ', $names)]), null, $names);
        }

        $fee = 0;
        $travel = 0;
        if ($type === OrderType::Delivery) {
            $minimum = $this->fees->minimumOrder($branch);
            if ($cart->subtotal() < $minimum) {
                return new RouteUnavailable('min_order', __('orders.unavailable.min_order', ['amount' => self::money($minimum)]));
            }
            $fee = $this->fees->for($branch, (float) $km, $cart->subtotal());
            $travel = $this->prep->travelMinutes($branch, (float) $km);
        }

        $prep = $this->prep->predict($branch, $cart->prepLines());

        $score = (float) $this->settings->get('routing.weight_distance', $scope, 1.0) * ($km ?? 0)
            + (float) $this->settings->get('routing.weight_load', $scope, 10.0) * $ratio
            + (float) $this->settings->get('routing.weight_prep', $scope, 0.5) * $prep
            - ($preferred ? (float) $this->settings->get('routing.weight_preferred', $scope, 3.0) : 0.0);

        return new Quote($branch, $type, $cart, $km, $fee, $prep, $prep + $travel, round($score, 3));
    }

    /**
     * The most useful reason across all candidates: what to change in the
     * cart first, then "very busy", then the soonest reopening.
     *
     * @param  list<RouteUnavailable>  $failures
     */
    private function explain(array $failures): RouteUnavailable
    {
        foreach (['items', 'min_order', 'overloaded'] as $reason) {
            foreach ($failures as $failure) {
                if ($failure->reason === $reason) {
                    return $failure;
                }
            }
        }

        $timed = array_values(array_filter($failures, fn (RouteUnavailable $f) => $f->availableAt !== null));
        usort($timed, fn (RouteUnavailable $a, RouteUnavailable $b) => $a->availableAt <=> $b->availableAt);

        return $timed[0] ?? $failures[0];
    }

    private function preferredBranchId(Customer $customer, int $brandId): ?int
    {
        $id = Order::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where('brand_id', $brandId)
            ->latest('id')
            ->value('branch_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * The dishes in the cart that are not offered for this kind of order,
     * each with the sentence that says so ("Fries is for pickup only.").
     *
     * @param  list<CartLine>  $lines
     * @return array<string, string> name → sentence
     */
    private static function keptToOtherTypes(array $lines, OrderType $type): array
    {
        $kept = [];
        foreach ($lines as $line) {
            if (BranchMenus::offersFor($line->product, $type)) {
                continue;
            }
            $name = $line->product->localized('name');
            $types = array_map(
                fn (OrderType $t): string => __('orders.unavailable.for_type.'.$t->value),
                array_values(array_filter(OrderType::cases(), fn (OrderType $t): bool => BranchMenus::offersFor($line->product, $t))),
            );
            $kept[$name] = __('orders.unavailable.order_types', [
                'item' => $name,
                'types' => implode(__('orders.unavailable.type_and'), $types),
            ]);
        }

        return $kept;
    }

    /** "18:00" today, "Fri 12:00" otherwise, in the branch's timezone. */
    private function clock(Branch $branch, ?CarbonImmutable $at): string
    {
        if ($at === null) {
            return '';
        }

        // translatedFormat follows the app locale (Laravel keeps Carbon's in step).
        $local = $at->setTimezone($branch->timezone);

        return $local->isSameDay(CarbonImmutable::now($branch->timezone))
            ? $local->format('H:i')
            : $local->translatedFormat('D H:i');
    }

    public static function money(int $minor): string
    {
        return number_format($minor / 100, 2).' '.config('platform.currency');
    }
}
