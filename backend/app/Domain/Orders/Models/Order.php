<?php

namespace App\Domain\Orders\Models;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Address;
use App\Domain\Customers\Models\Customer;
use App\Domain\Dispatch\Models\Trip;
use App\Domain\Loyalty\Models\LoyaltyEntry;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Orders\Enums\OrderChannel;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\OrderType;
use App\Domain\Orders\Enums\PaymentMethod;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Tenancy\BelongsToTenant;
use App\Domain\Tenancy\TenantOwned;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Status, timestamps and escalation fields are written only by
 * OrderStateMachine and the acceptance monitor; never set them directly.
 *
 * @property int $id
 * @property string $code
 * @property string|null $tracking_token secret of the public tracking link
 * @property int $company_id
 * @property int $brand_id
 * @property int $branch_id
 * @property int $original_branch_id
 * @property int $customer_id
 * @property int|null $driver_id users.id of the driver
 * @property int|null $trip_id
 * @property int|null $trip_sequence stop order within the trip
 * @property int|null $address_id
 * @property OrderChannel $channel
 * @property OrderType $type
 * @property OrderStatus $status
 * @property int $subtotal
 * @property int $delivery_fee
 * @property int $discount coupon and points together
 * @property int $points_redeemed
 * @property int $points_discount minor units, part of $discount
 * @property int $total
 * @property string $currency
 * @property int|null $coupon_id
 * @property PaymentMethod $payment_method
 * @property PaymentStatus $payment_status
 * @property string|null $payment_reference
 * @property float|null $delivery_lat
 * @property float|null $delivery_lng
 * @property array<string, string|null>|null $delivery_address
 * @property float|null $distance_km
 * @property string|null $delivery_otp
 * @property int $predicted_prep_min
 * @property int|null $actual_prep_min
 * @property int $quoted_eta_min
 * @property CarbonImmutable|null $pending_since
 * @property CarbonImmutable|null $accepted_at
 * @property CarbonImmutable|null $ready_at predicted
 * @property CarbonImmutable|null $ready_actual_at
 * @property CarbonImmutable|null $promised_at
 * @property CarbonImmutable|null $arrived_at the driver reached the customer
 * @property string|null $proof_method otp|photo
 * @property string|null $proof_photo_path on the private (local) disk; removed after platform.privacy.proof_photo_days
 * @property int|null $cash_collected minor units, cash orders only
 * @property string|null $failed_reason
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $cancelled_at
 * @property int $escalation_level
 * @property int $reroute_count
 * @property string|null $notes
 * @property array{plate: string, color: string, make: string|null}|null $vehicle drive-thru: the car to look for
 * @property bool $start_on_way drive-thru: the kitchen holds the order until the customer sets off
 * @property CarbonImmutable|null $pickup_at drive-thru: the pickup time the customer chose
 * @property CarbonImmutable|null $kitchen_start_at drive-thru: when the kitchen should start a pickup-time order (set on accepting)
 * @property CarbonImmutable|null $kitchen_started_at drive-thru: when the kitchen was told to start it
 * @property int|null $lane drive-thru: the lane the customer pulled into (1 = first)
 * @property CarbonImmutable|null $customer_on_way_at drive-thru: the customer set off
 * @property CarbonImmutable|null $customer_arrived_at drive-thru: the customer is at the branch
 * @property int|null $customer_distance_m drive-thru: metres from the branch at the last shared location
 * @property CarbonImmutable|null $customer_located_at drive-thru: when the customer last shared their location
 * @property string|null $cancel_reason
 * @property string $idempotency_key
 * @property string $request_hash
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read Branch $branch
 * @property-read Brand $brand
 * @property-read Customer $customer
 * @property-read User|null $driver
 * @property-read Trip|null $trip
 * @property-read Collection<int, OrderItem> $items
 * @property-read Collection<int, OrderEvent> $events
 * @property-read Rating|null $rating
 * @property-read Collection<int, LoyaltyEntry> $loyaltyEntries
 */
class Order extends Model implements TenantOwned
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    public static function tenantKey(): array
    {
        return ['branch_id', 'branch'];
    }

    protected function casts(): array
    {
        return [
            'channel' => OrderChannel::class,
            'type' => OrderType::class,
            'status' => OrderStatus::class,
            'payment_method' => PaymentMethod::class,
            'payment_status' => PaymentStatus::class,
            'subtotal' => 'integer',
            'delivery_fee' => 'integer',
            'discount' => 'integer',
            'points_redeemed' => 'integer',
            'points_discount' => 'integer',
            'total' => 'integer',
            'delivery_lat' => 'float',
            'delivery_lng' => 'float',
            // Personal data, encrypted at rest (never searched by value).
            'delivery_address' => 'encrypted:array',
            'notes' => 'encrypted',
            'vehicle' => 'encrypted:array',
            'start_on_way' => 'boolean',
            'lane' => 'integer',
            'customer_on_way_at' => 'immutable_datetime',
            'pickup_at' => 'immutable_datetime',
            'kitchen_start_at' => 'immutable_datetime',
            'kitchen_started_at' => 'immutable_datetime',
            'customer_arrived_at' => 'immutable_datetime',
            'customer_distance_m' => 'integer',
            'customer_located_at' => 'immutable_datetime',
            'distance_km' => 'float',
            'predicted_prep_min' => 'integer',
            'actual_prep_min' => 'integer',
            'quoted_eta_min' => 'integer',
            'pending_since' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime',
            'ready_at' => 'immutable_datetime',
            'ready_actual_at' => 'immutable_datetime',
            'promised_at' => 'immutable_datetime',
            'arrived_at' => 'immutable_datetime',
            'trip_sequence' => 'integer',
            'cash_collected' => 'integer',
            'delivered_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'escalation_level' => 'integer',
            'reroute_count' => 'integer',
        ];
    }

    /**
     * Short, unambiguous code for the receipt, the kitchen ticket and
     * WhatsApp ("Order K7Q4MZ"). No 0/O/1/I.
     */
    public static function newCode(): string
    {
        do {
            $code = Str::of(Str::random(32))->upper()->replaceMatches('/[^A-HJ-NP-Z2-9]/', '')->substr(0, 6)->value();
        } while (strlen($code) < 6 || self::withoutGlobalScopes()->where('code', $code)->exists());

        return $code;
    }

    /** The secret of the public tracking link: 32 URL-safe characters. */
    public static function newTrackingToken(): string
    {
        return Str::random(32);
    }

    /** The shareable tracking page: {APP_URL}/t/{code}?k={token}. */
    public function trackingUrl(): ?string
    {
        return $this->tracking_token === null
            ? null
            : rtrim((string) config('app.url'), '/').'/t/'.$this->code.'?k='.$this->tracking_token;
    }

    /**
     * Drive-thru "start when I set off": the kitchen waits until the
     * customer is on their way (or has arrived). Only before cooking starts.
     */
    public function isHeldForCustomer(): bool
    {
        return $this->start_on_way
            && $this->customer_on_way_at === null
            && $this->customer_arrived_at === null
            && in_array($this->status, [OrderStatus::Placed, OrderStatus::PendingAcceptance, OrderStatus::Accepted], true);
    }

    /**
     * A drive-thru order for a pickup time the kitchen has not started yet
     * (it starts at kitchen_start_at, or as soon as the car arrives).
     */
    public function isWaitingForPickupTime(): bool
    {
        return $this->pickup_at !== null
            && $this->kitchen_started_at === null
            && $this->customer_arrived_at === null
            && in_array($this->status, [OrderStatus::Placed, OrderStatus::PendingAcceptance, OrderStatus::Accepted], true);
    }

    /** Held for its customer, or waiting for its pickup time. */
    public function isOnHold(): bool
    {
        return $this->isHeldForCustomer() || $this->isWaitingForPickupTime();
    }

    /**
     * Orders the kitchen is not holding for their customer or pickup time.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeNotHeld(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->where('start_on_way', false)
            ->orWhereNotNull('customer_on_way_at')
            ->orWhereNotNull('customer_arrived_at'))
            ->where(fn (Builder $q) => $q->whereNull('pickup_at')
                ->orWhereNotNull('kitchen_started_at')
                ->orWhereNotNull('customer_arrived_at'));
    }

    /**
     * What the customer reads for [status] (the order's own by default). An
     * order the system cancelled because no one accepted it in time was
     * missed by the restaurant, not refused, and says so.
     */
    public function statusLabel(?string $status = null): string
    {
        $status ??= $this->status->value;
        if ($status === OrderStatus::CancelledByBranch->value && $this->cancel_reason === 'not_accepted') {
            return __('orders.status.not_accepted');
        }

        return __('orders.status.'.$status);
    }

    public function isDelivery(): bool
    {
        return $this->type === OrderType::Delivery;
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'driver_id');
    }

    /** @return BelongsTo<Trip, $this> */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /** @return BelongsTo<Address, $this> */
    public function address(): BelongsTo
    {
        return $this->belongsTo(Address::class)->withTrashed();
    }

    /** @return BelongsTo<Coupon, $this> */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /** @return HasMany<OrderItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /** @return HasOne<Rating, $this> */
    public function rating(): HasOne
    {
        return $this->hasOne(Rating::class);
    }

    /** @return HasMany<LoyaltyEntry, $this> */
    public function loyaltyEntries(): HasMany
    {
        return $this->hasMany(LoyaltyEntry::class);
    }

    /** @return HasMany<OrderEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('id');
    }
}
