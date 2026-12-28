<?php

namespace App\Domain\Orders;

use App\Domain\Branches\Models\Branch;
use App\Domain\Customers\Models\Address;
use App\Domain\Customers\Models\Customer;
use App\Domain\Customers\Models\Vehicle;
use App\Domain\Loyalty\LoyaltyQuote;
use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Loyalty\LoyaltySettings;
use App\Domain\Loyalty\LoyaltyTiers;
use App\Domain\Loyalty\Referrals;
use App\Domain\Marketing\AppliedCoupon;
use App\Domain\Marketing\Coupons;
use App\Domain\Marketing\Models\CartSnapshot;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Orders\DriveThru\PickupTimes;
use App\Domain\Orders\Enums\ActorType;
use App\Domain\Orders\Enums\OrderChannel;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderEvent;
use App\Domain\Orders\Payments\Payments;
use App\Domain\Orders\Pricing\CartPricer;
use App\Domain\Orders\Pricing\PricedLine;
use App\Domain\Orders\Routing\Quote;
use App\Domain\Orders\Routing\RouteUnavailable;
use App\Domain\Orders\Routing\RoutingService;
use App\Domain\Orders\Support\Actor;
use App\Domain\Orders\Support\OverloadGuard;
use App\Domain\Shared\Settings\SettingsService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Quote and place orders.
 *
 * quote(): routing + prices + ETA, coupon and loyalty points, no side
 * effects (the cart screen calls it on every change).
 * place(): the same quote, then in one transaction the order, its items and
 * option snapshots, the coupon use, the points spent, the referral and the
 * card hold. The order then goes straight to the kitchen (auto-accept) or
 * starts ringing the branch.
 *
 * Retrying with the same Idempotency-Key returns the first order instead of
 * creating a second one.
 *
 * Delivery fee: a free-delivery coupon waives it; otherwise a tier's monthly
 * free delivery does (signed-in customers, applied automatically). Either way
 * the quote's and the order's delivery_fee is what the customer pays (never
 * below zero) and `free_delivery` says why it is free.
 */
final class Checkout
{
    public function __construct(
        private readonly CartPricer $pricer,
        private readonly RoutingService $routing,
        private readonly Coupons $coupons,
        private readonly Payments $payments,
        private readonly OrderStateMachine $machine,
        private readonly OverloadGuard $overload,
        private readonly SettingsService $settings,
        private readonly LoyaltyService $loyalty,
        private readonly Referrals $referrals,
        private readonly LoyaltyTiers $tiers,
        private readonly PickupTimes $pickupTimes,
    ) {}

    /**
     * `discount` is the coupon and the points together; points apply only
     * for a signed-in customer.
     *
     * @param  array<string, mixed>  $input  validated QuoteRequest / CheckoutRequest data
     * @return array{quote: Quote, discount: int, coupon: Coupon|null, applied: AppliedCoupon|null, free_delivery: 'coupon'|'perk'|null, loyalty: LoyaltyQuote, lat: float|null, lng: float|null, address: Address|null}
     *
     * @throws RouteUnavailable|ValidationException
     */
    public function quote(array $input, ?User $user): array
    {
        $customer = $user === null ? null : Customer::for($user);
        $type = OrderType::from((string) $input['type']);
        $brandId = (int) $input['brand_id'];
        $lines = $this->pricer->resolve($brandId, $input['items']);

        $address = null;
        $lat = $lng = null;

        if ($type === OrderType::Delivery) {
            if (isset($input['address_id'])) {
                if ($customer === null) {
                    throw ValidationException::withMessages(['address_id' => __('validation.exists', ['attribute' => __('validation.attributes.address_id')])]);
                }
                $address = Address::query()->where('customer_id', $customer->id)->find((int) $input['address_id']);
                if ($address === null) {
                    throw ValidationException::withMessages(['address_id' => __('validation.exists', ['attribute' => __('validation.attributes.address_id')])]);
                }
                [$lat, $lng] = [$address->lat, $address->lng];
            } else {
                [$lat, $lng] = [(float) $input['lat'], (float) $input['lng']];
            }

            // A branch picked with "Change branch" cooks it when it delivers here.
            $chosen = isset($input['branch_id']) ? (int) $input['branch_id'] : null;
            $quote = $this->routing->forDelivery($brandId, $lat, $lng, $lines, $customer, chosenBranchId: $chosen);
        } else {
            $branch = Branch::withoutGlobalScopes()->where('brand_id', $brandId)->find((int) $input['branch_id']);
            if ($branch === null) {
                throw ValidationException::withMessages(['branch_id' => __('validation.exists', ['attribute' => __('validation.attributes.branch_id')])]);
            }
            if ($type === OrderType::DriveThru && ! $branch->drive_thru) {
                throw ValidationException::withMessages(['branch_id' => __('orders.drive_thru.unavailable')]);
            }
            $quote = $this->routing->forPickup($branch, $lines, type: $type);
        }

        $applied = null;
        $discount = 0;
        $freeDelivery = null;
        if (! empty($input['coupon_code'])) {
            $applied = $this->coupons->apply((string) $input['coupon_code'], $quote, $customer);
            $discount = $applied->discount;
            if ($applied->waivedFee > 0) {
                $quote = self::withDeliveryFee($quote, $quote->deliveryFee - $applied->waivedFee);
                $freeDelivery = 'coupon';
            }
        }

        if ($freeDelivery === null && $customer !== null && $quote->type === OrderType::Delivery && $quote->deliveryFee > 0) {
            $settings = LoyaltySettings::forBrand($quote->branch->company_id, $brandId);
            if ($settings->enabled && $this->tiers->freeDeliveriesLeft($customer, $settings) > 0) {
                $quote = self::withDeliveryFee($quote, 0);
                $freeDelivery = 'perk';
            }
        }

        $loyalty = $this->loyalty->quote(
            $customer,
            $quote->branch->company_id,
            $brandId,
            $quote->subtotal(),
            $customer === null ? 0 : (int) ($input['points'] ?? 0),
            $discount,
        );

        return [
            'quote' => $quote,
            'discount' => $discount + $loyalty->discount(),
            'coupon' => $applied?->coupon,
            'applied' => $applied,
            'free_delivery' => $freeDelivery,
            'loyalty' => $loyalty,
            'lat' => $lat,
            'lng' => $lng,
            'address' => $address,
        ];
    }

    /**
     * @param  array<string, mixed>  $input  validated CheckoutRequest data
     * @return array{order: Order, replayed: bool}
     *
     * @throws RouteUnavailable|ValidationException|ConflictHttpException
     */
    public function place(array $input, User $user, string $idempotencyKey, OrderChannel $channel = OrderChannel::App): array
    {
        $customer = Customer::for($user);
        $hash = hash('sha256', (string) json_encode(self::canonical($input)));

        if ($existing = $this->replay($customer, $idempotencyKey, $hash)) {
            return ['order' => $existing, 'replayed' => true];
        }

        $method = PaymentMethod::from((string) $input['payment_method']);
        if (! $this->payments->supports($method)) {
            throw ValidationException::withMessages(['payment_method' => __('orders.payment.card_unavailable')]);
        }

        $referrer = $this->referrals->referrerFor($customer, isset($input['referral_code']) ? (string) $input['referral_code'] : null);

        ['quote' => $quote, 'discount' => $discount, 'coupon' => $coupon, 'applied' => $applied, 'free_delivery' => $freeDelivery, 'loyalty' => $loyalty, 'lat' => $lat, 'lng' => $lng, 'address' => $address] = $this->quote($input, $user);
        $branch = $quote->branch;
        $now = CarbonImmutable::now();
        ['car' => $car, 'save' => $saveCar] = $this->car($input, $customer, $quote->type);
        $pickupAt = $this->pickupAt($input, $quote, $now);

        try {
            $order = DB::transaction(function () use ($input, $customer, $idempotencyKey, $hash, $channel, $method, $quote, $discount, $coupon, $applied, $freeDelivery, $loyalty, $referrer, $lat, $lng, $address, $branch, $now, $car, $saveCar, $pickupAt) {
                if ($saveCar && $car !== null) {
                    $this->keepCar($customer, $car);
                }
                $typed = [];
                if ($address === null && $lat !== null && $lng !== null && (bool) ($input['save_address'] ?? false)) {
                    $address = $this->keepAddress($customer, $lat, $lng, (array) ($input['address'] ?? []));
                    $typed = array_filter(self::addressDetails((array) ($input['address'] ?? [])), fn (?string $value) => $value !== null);
                }

                $order = Order::query()->create([
                    'code' => Order::newCode(),
                    'tracking_token' => Order::newTrackingToken(),
                    'company_id' => $branch->company_id,
                    'brand_id' => $branch->brand_id,
                    'branch_id' => $branch->id,
                    'original_branch_id' => $branch->id,
                    'customer_id' => $customer->id,
                    'address_id' => $address?->id,
                    'channel' => $channel,
                    'type' => $quote->type,
                    'status' => OrderStatus::Placed,
                    'subtotal' => $quote->subtotal(),
                    'delivery_fee' => $quote->deliveryFee,
                    'discount' => $discount,
                    'points_redeemed' => $loyalty->appliedPoints,
                    'points_discount' => $loyalty->discount(),
                    'free_delivery_perk' => $freeDelivery === 'perk',
                    'total' => $quote->subtotal() + $quote->deliveryFee - $discount,
                    'currency' => (string) config('platform.currency'),
                    'coupon_id' => $coupon?->id,
                    'payment_method' => $method,
                    'payment_status' => PaymentStatus::Pending,
                    'delivery_lat' => $lat,
                    'delivery_lng' => $lng,
                    'delivery_address' => $address !== null ? [...$address->snapshot(), ...$typed] : (isset($input['address']) ? (array) $input['address'] : null),
                    'distance_km' => $quote->distanceKm,
                    'delivery_otp' => $quote->type === OrderType::Delivery ? str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT) : null,
                    'predicted_prep_min' => $quote->prepMinutes,
                    'quoted_eta_min' => $quote->etaMinutes,
                    'promised_at' => $pickupAt ?? $now->addMinutes($quote->etaMinutes),
                    'notes' => $input['notes'] ?? null,
                    'vehicle' => $car,
                    'start_on_way' => $quote->type === OrderType::DriveThru && ($input['start'] ?? 'now') === 'on_the_way',
                    'pickup_at' => $pickupAt,
                    'idempotency_key' => $idempotencyKey,
                    'request_hash' => $hash,
                ]);

                $this->storeItems($order, $quote);

                OrderEvent::query()->create([
                    'order_id' => $order->id,
                    'type' => 'status',
                    'from_status' => null,
                    'to_status' => OrderStatus::Placed->value,
                    'actor_type' => ActorType::Customer,
                    'actor_id' => $customer->user_id,
                    'meta' => ['branch_id' => $branch->id, 'score' => $quote->score, 'eta_min' => $quote->etaMinutes],
                    'created_at' => $now,
                ]);

                if ($coupon !== null && $applied !== null) {
                    $this->coupons->redeem($coupon, $order, $applied->saving());
                }

                $this->loyalty->redeem($customer, $order, $loyalty->appliedPoints);

                $this->payments->authorize($order);
                $order->save();

                $customer->forceFill([
                    'orders_count' => $customer->orders_count + 1,
                    'last_order_at' => $now,
                    ...($referrer === null ? [] : ['referred_by' => $referrer->id]),
                ])->save();

                $this->hand($order, $branch);

                return $order;
            });
        } catch (UniqueConstraintViolationException $e) {
            // Two identical requests raced; the other one won.
            if ($existing = $this->replay($customer, $idempotencyKey, $hash)) {
                return ['order' => $existing, 'replayed' => true];
            }
            throw $e;
        }

        // The cart became an order: no abandoned-cart reminder for this brand.
        CartSnapshot::query()->where('customer_id', $customer->id)->where('brand_id', $branch->brand_id)->delete();

        $this->overload->evaluate($branch->refresh());

        return ['order' => $order->refresh(), 'replayed' => false];
    }

    /** The same quote with another delivery fee (free delivery), never below zero. */
    /**
     * Drive-thru "at a time I choose": the pickup time, when the branch
     * offers it.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    private function pickupAt(array $input, Quote $quote, CarbonImmutable $now): ?CarbonImmutable
    {
        if ($quote->type !== OrderType::DriveThru || ($input['start'] ?? 'now') !== 'scheduled') {
            return null;
        }
        $at = CarbonImmutable::parse((string) $input['pickup_at'])->utc()->startOfMinute();
        if (! $this->pickupTimes->allows($quote->branch, $at, $now)) {
            throw ValidationException::withMessages(['pickup_at' => __('orders.drive_thru.pickup_time_unavailable')]);
        }

        return $at;
    }

    private static function withDeliveryFee(Quote $quote, int $fee): Quote
    {
        return new Quote(
            branch: $quote->branch,
            type: $quote->type,
            cart: $quote->cart,
            distanceKm: $quote->distanceKm,
            deliveryFee: max(0, $fee),
            prepMinutes: $quote->prepMinutes,
            etaMinutes: $quote->etaMinutes,
            score: $quote->score,
        );
    }

    /**
     * Auto-accept straight into the kitchen, or ring the branch.
     */
    private function hand(Order $order, Branch $branch): void
    {
        $autoAccept = $branch->auto_accept
            || (bool) $this->settings->get('order.auto_accept', $branch->settingScope(), false);

        $this->machine->transition(
            $order,
            $autoAccept ? OrderStatus::Accepted : OrderStatus::PendingAcceptance,
            Actor::system(),
            $autoAccept ? ['auto' => true] : [],
        );
    }

    private function storeItems(Order $order, Quote $quote): void
    {
        foreach ($quote->cart->lines as $priced) {
            /** @var PricedLine $priced */
            $product = $priced->line->product;
            $item = $order->items()->create([
                'product_id' => $product->id,
                'name_en' => $product->name_en,
                'name_ar' => $product->name_ar,
                'unit_price' => $priced->unitPrice,
                'options_total' => $priced->optionsTotal,
                'quantity' => $priced->line->quantity,
                'line_total' => $priced->lineTotal(),
                'prep_minutes' => $product->prep_minutes,
                'notes' => $priced->line->notes,
            ]);

            foreach ($priced->line->options as $option) {
                $item->options()->create([
                    'option_id' => $option->id,
                    'group_name_en' => $option->group->name_en,
                    'group_name_ar' => $option->group->name_ar,
                    'name_en' => $option->name_en,
                    'name_ar' => $option->name_ar,
                    'price_delta' => $option->price_delta,
                ]);
            }
        }
    }

    private function replay(Customer $customer, string $key, string $hash): ?Order
    {
        $existing = Order::withoutGlobalScopes()
            ->where('customer_id', $customer->id)
            ->where('idempotency_key', $key)
            ->first();

        if ($existing !== null && ! hash_equals($existing->request_hash, $hash)) {
            throw new ConflictHttpException(__('orders.errors.idempotency_mismatch'));
        }

        return $existing;
    }

    /**
     * Same order, same hash, whatever the key order in the JSON.
     *
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function canonical(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn ($v) => is_array($v) ? self::canonical($v) : $v, $value);
    }

    /**
     * The car a drive-thru order is collected in: a saved one, or one typed
     * at checkout (kept for next time when asked).
     *
     * @param  array<string, mixed>  $input
     * @return array{car: array{plate: string, color: string, make: string|null}|null, save: bool}
     */
    private function car(array $input, Customer $customer, OrderType $type): array
    {
        if ($type !== OrderType::DriveThru) {
            return ['car' => null, 'save' => false];
        }
        if (isset($input['vehicle_id'])) {
            $saved = $customer->vehicles()->find((int) $input['vehicle_id']);
            if ($saved === null) {
                throw ValidationException::withMessages(['vehicle_id' => __('validation.exists', ['attribute' => 'vehicle'])]);
            }

            return ['car' => $saved->snapshot(), 'save' => false];
        }
        $car = Vehicle::clean((array) ($input['vehicle'] ?? []));
        if ($car['plate'] === '' || $car['color'] === '') {
            throw ValidationException::withMessages(['vehicle' => __('orders.drive_thru.car_needed')]);
        }

        return ['car' => $car, 'save' => (bool) ($input['save_vehicle'] ?? false)];
    }

    /**
     * Saves a car typed at checkout, unless the customer already has that
     * plate. Their first car becomes the default.
     *
     * @param  array{plate: string, color: string, make: string|null}  $car
     */
    private function keepCar(Customer $customer, array $car): void
    {
        if ($customer->vehicles()->where('plate', $car['plate'])->exists() || $customer->vehicles()->count() >= Vehicle::MAX_PER_CUSTOMER) {
            return;
        }
        $customer->vehicles()->create([...$car, 'is_default' => ! $customer->vehicles()->exists()]);
    }

    /**
     * A pin typed at checkout, kept in the customer's addresses: once per
     * spot (about 10 m), the first one their default. On a spot they already
     * saved, what they typed now fills its empty fields; the order itself
     * goes out with everything typed (a tower has many doors).
     *
     * @param  array<array-key, mixed>  $details
     */
    private function keepAddress(Customer $customer, float $lat, float $lng, array $details): Address
    {
        $existing = $customer->addresses()->get()
            ->first(fn (Address $a) => round($a->lat, 4) === round($lat, 4) && round($a->lng, 4) === round($lng, 4));
        $typed = self::addressDetails($details);
        if ($existing !== null) {
            $existing->update(array_filter($typed, fn (?string $value, string $key) => $value !== null && blank($existing->getAttribute($key)), ARRAY_FILTER_USE_BOTH));

            return $existing;
        }

        return $customer->addresses()->create([
            ...$typed,
            'label' => self::addressText($details, 'label', 40) ?? __('orders.saved_address_label'),
            'lat' => $lat,
            'lng' => $lng,
            'is_default' => ! $customer->addresses()->exists(),
        ]);
    }

    /**
     * The door details typed at checkout, trimmed to what an address holds.
     *
     * @param  array<array-key, mixed>  $details
     * @return array<string, string|null>
     */
    private static function addressDetails(array $details): array
    {
        return [
            'zone' => self::addressText($details, 'zone', 10),
            'street' => self::addressText($details, 'street', 255),
            'building' => self::addressText($details, 'building', 60),
            'floor' => self::addressText($details, 'floor', 20),
            'apartment' => self::addressText($details, 'apartment', 20),
            'directions' => self::addressText($details, 'directions', 500),
            'phone' => self::addressText($details, 'phone', 20),
            'car_plate' => self::addressText($details, 'car_plate', 15),
        ];
    }

    /** @param  array<array-key, mixed>  $details */
    private static function addressText(array $details, string $key, int $max): ?string
    {
        $value = $details[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? mb_substr(trim($value), 0, $max) : null;
    }
}
