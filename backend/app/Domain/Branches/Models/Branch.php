<?php

namespace App\Domain\Branches\Models;

use App\Domain\Branches\Enums\BranchStatus;
use App\Domain\Branches\Support\GeoJsonPolygon;
use App\Domain\Branches\Support\OpeningHours;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Orders\Models\Order;
use App\Domain\Shared\Concerns\HasLocalizedFields;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Tenancy\BelongsToTenant;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Tenancy\TenantOwned;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * One physical restaurant of a brand.
 *
 * @property int $id
 * @property int $company_id
 * @property int $brand_id
 * @property string $slug
 * @property string $name_en
 * @property string $name_ar
 * @property string|null $logo_path the branch's own logo; null follows the brand
 * @property string|null $cover_path
 * @property array{primary?: string, secondary?: string}|null $colors
 * @property string|null $tagline_en
 * @property string|null $tagline_ar
 * @property string $menu_mode 'shared' (the brand menu) or 'own'
 * @property string|null $phone
 * @property string|null $address_en
 * @property string|null $address_ar
 * @property float $lat
 * @property float $lng
 * @property array<string, mixed>|null $delivery_zone
 * @property float|null $zone_min_lat
 * @property float|null $zone_max_lat
 * @property float|null $zone_min_lng
 * @property float|null $zone_max_lng
 * @property string $timezone
 * @property array<string, list<array{0: string, 1: string}>>|null $opening_hours
 * @property BranchStatus $status
 * @property CarbonImmutable|null $paused_until
 * @property int $busy_extra_minutes
 * @property bool $auto_accept
 * @property int $max_parallel_orders
 * @property bool $auto_throttled set when the system (not a manager) made it busy or paused
 * @property string|null $google_review_url
 * @property bool $is_active
 * @property bool $drive_thru
 * @property array<array-key, array<string, string|null>>|null $drive_thru_lanes lanes as {en, ar}; the admin form may key them
 * @property int $drive_thru_approach_m within this many metres the kitchen is told the car is close
 * @property int $drive_thru_arrival_m within this many metres a sharing customer counts as here
 * @property-read Brand $brand
 * @property-read Company $company
 * @property-read Pivot|null $pivot set when loaded through a user's branches
 */
class Branch extends Model implements TenantOwned
{
    use BelongsToTenant;

    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    use HasLocalizedFields;

    protected $fillable = [
        'company_id', 'brand_id', 'slug', 'name_en', 'name_ar', 'logo_path', 'cover_path', 'colors', 'tagline_en', 'tagline_ar', 'menu_mode', 'phone', 'address_en', 'address_ar',
        'lat', 'lng', 'delivery_zone', 'timezone', 'opening_hours', 'status', 'paused_until',
        'busy_extra_minutes', 'auto_accept', 'max_parallel_orders', 'auto_throttled', 'google_review_url', 'is_active',
        'drive_thru', 'drive_thru_lanes', 'drive_thru_approach_m', 'drive_thru_arrival_m',
    ];

    public static function tenantKey(): array
    {
        return ['id', 'branch'];
    }

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'zone_min_lat' => 'float',
            'zone_max_lat' => 'float',
            'zone_min_lng' => 'float',
            'zone_max_lng' => 'float',
            'colors' => 'array',
            'delivery_zone' => 'array',
            'opening_hours' => 'array',
            'status' => BranchStatus::class,
            'paused_until' => 'immutable_datetime',
            'busy_extra_minutes' => 'integer',
            'auto_accept' => 'boolean',
            'max_parallel_orders' => 'integer',
            'auto_throttled' => 'boolean',
            'is_active' => 'boolean',
            'drive_thru' => 'boolean',
            'drive_thru_lanes' => 'array',
            'drive_thru_approach_m' => 'integer',
            'drive_thru_arrival_m' => 'integer',
        ];
    }

    /**
     * The drive-thru lanes' names in one language, in order (lane 1 first).
     *
     * @return list<string>
     */
    public function laneNames(?string $locale = null): array
    {
        $locale ??= app()->getLocale();
        $names = [];
        foreach (array_values($this->drive_thru_lanes ?? []) as $i => $lane) {
            $name = trim((string) ($lane[$locale] ?? $lane['en'] ?? ''));
            $names[] = $name !== '' ? $name : (string) __('orders.drive_thru.lane', ['number' => $i + 1], $locale);
        }

        return $names;
    }

    protected static function booted(): void
    {
        // New or removed brands/branches change who sees what.
        $forget = static fn () => app(TenantContext::class)->forget();
        static::created($forget);
        static::deleted($forget);
        // Keep the brand's company and the zone bounding box in sync.
        static::saving(function (Branch $branch): void {
            if ($branch->isDirty('brand_id') || ! $branch->company_id) {
                $branch->company_id = Brand::withoutGlobalScopes()->whereKey($branch->brand_id)->value('company_id');
            }

            if ($branch->isDirty('delivery_zone')) {
                $box = $branch->delivery_zone ? GeoJsonPolygon::bbox($branch->delivery_zone) : null;
                $branch->zone_min_lat = $box['min_lat'] ?? null;
                $branch->zone_max_lat = $box['max_lat'] ?? null;
                $branch->zone_min_lng = $box['min_lng'] ?? null;
                $branch->zone_max_lng = $box['max_lng'] ?? null;
            }
        });
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return HasMany<BranchHourException, $this> */
    public function hourExceptions(): HasMany
    {
        return $this->hasMany(BranchHourException::class);
    }

    /** @return HasMany<BranchProduct, $this> */
    public function productOverrides(): HasMany
    {
        return $this->hasMany(BranchProduct::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('role')->withTimestamps();
    }

    public function hours(): OpeningHours
    {
        $rows = $this->relationLoaded('hourExceptions')
            ? $this->hourExceptions
            : $this->hourExceptions()->where('date', '>=', CarbonImmutable::now($this->timezone)->subDay()->toDateString())->get();

        $exceptions = [];
        foreach ($rows as $exception) {
            $exceptions[$exception->date->format('Y-m-d')] = $exception->is_closed ? [] : ($exception->hours ?? []);
        }

        return new OpeningHours($this->opening_hours ?? [], $exceptions, $this->timezone);
    }

    /**
     * Status as it is right now: a pause (or a close-for-today) whose end time
     * has passed counts as open again, so "pause 30 min" needs no job to undo
     * it. Closed without an end stays closed until someone reopens it.
     */
    public function effectiveStatus(?CarbonInterface $moment = null): BranchStatus
    {
        $moment ??= CarbonImmutable::now();

        // A pause, or a "closed for today", whose end has passed is open again.
        if (in_array($this->status, [BranchStatus::Paused, BranchStatus::Closed], true)
            && $this->paused_until !== null
            && $this->paused_until->lessThanOrEqualTo($moment)) {
            return BranchStatus::Open;
        }

        return $this->status;
    }

    /**
     * Ready to take a new order at $moment: active, open or busy (or a pause
     * that has ended) and inside opening hours.
     */
    public function acceptsOrdersAt(?CarbonInterface $moment = null): bool
    {
        $moment ??= CarbonImmutable::now();

        return $this->is_active
            && $this->effectiveStatus($moment)->acceptsOrders()
            && $this->hours()->isOpenAt($moment);
    }

    /** Where this branch's cascading settings are read from. */
    public function settingScope(): SettingScope
    {
        return new SettingScope($this->company_id, $this->brand_id, $this->id);
    }

    public function coversPoint(float $lat, float $lng): bool
    {
        return $this->delivery_zone !== null && GeoJsonPolygon::contains($this->delivery_zone, $lat, $lng);
    }

    protected static function newFactory(): BranchFactory
    {
        return BranchFactory::new();
    }
}
