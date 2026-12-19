<?php

namespace App\Domain\Customers\Models;

use App\Domain\Branches\Models\Company;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A customer's profile: one per user, shared by every brand of the company
 * (one account, one loyalty balance).
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $company_id
 * @property CarbonImmutable|null $birthday
 * @property bool $wa_opt_in
 * @property bool $push_opt_in
 * @property bool $wa_order_updates
 * @property bool $email_order_updates
 * @property bool $push_marketing
 * @property string $referral_code
 * @property int|null $referred_by
 * @property int $points
 * @property string $tier a Tier value
 * @property int $tier_points base-rate points of the last 12 months' delivered spend
 * @property CarbonImmutable|null $tier_updated_at
 * @property int $orders_count
 * @property CarbonImmutable|null $last_order_at
 * @property-read User $user
 */
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'company_id', 'birthday', 'wa_opt_in', 'push_opt_in', 'wa_order_updates', 'email_order_updates', 'push_marketing', 'referral_code', 'referred_by'];

    protected function casts(): array
    {
        return [
            'birthday' => 'immutable_date',
            'wa_opt_in' => 'boolean',
            'push_opt_in' => 'boolean',
            'wa_order_updates' => 'boolean',
            'email_order_updates' => 'boolean',
            'push_marketing' => 'boolean',
            'points' => 'integer',
            'tier_points' => 'integer',
            'tier_updated_at' => 'immutable_datetime',
            'orders_count' => 'integer',
            'last_order_at' => 'immutable_datetime',
        ];
    }

    /**
     * The profile for a user, created on first use.
     */
    public static function for(User $user): self
    {
        $customer = self::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['company_id' => $user->company_id, 'referral_code' => self::newReferralCode()],
        );

        // A new row lacks its database defaults (points, tier, counters) until re-read.
        return $customer->wasRecentlyCreated ? $customer->refresh() : $customer;
    }

    public static function newReferralCode(): string
    {
        do {
            // No 0/O/1/I: codes are read aloud and typed on phones.
            $code = Str::of(Str::random(24))->upper()->replaceMatches('/[^A-HJ-NP-Z2-9]/', '')->substr(0, 7)->value();
        } while (strlen($code) < 7 || self::query()->where('referral_code', $code)->exists());

        return $code;
    }

    /**
     * The company the customer belongs to: their own, else that of their
     * latest order (customers who signed up through the app have none).
     */
    public function homeCompanyId(): ?int
    {
        if ($this->company_id !== null) {
            return $this->company_id;
        }

        $companyId = Order::withoutGlobalScopes()->where('customer_id', $this->id)->latest('id')->value('company_id');

        return $companyId === null ? null : (int) $companyId;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<Address, $this> */
    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    /** @return HasMany<Vehicle, $this> */
    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }
}
