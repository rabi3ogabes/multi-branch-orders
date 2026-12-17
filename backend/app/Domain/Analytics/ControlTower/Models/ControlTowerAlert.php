<?php

namespace App\Domain\Analytics\ControlTower\Models;

use App\Domain\Analytics\ControlTower\Enums\AlertKind;
use App\Domain\Analytics\ControlTower\Enums\AlertSeverity;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Orders\Models\Order;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One item of the control tower's alerts feed. Written by AlertFeed only.
 * `title` and `body` hold the text in the app's default language (for
 * exports and logs); the page renders them in the viewer's language from
 * `kind` and the placeholders kept in `meta.replace`.
 *
 * Visibility is decided by ControlTowerAccess (not a tenant scope): HQ sees
 * the company, managers the alerts of their branches.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $brand_id
 * @property int|null $branch_id
 * @property int|null $driver_id drivers.id
 * @property int|null $order_id
 * @property AlertKind $kind
 * @property AlertSeverity $severity
 * @property string $subject_key order:12 | branch:3 | driver:7
 * @property string $title
 * @property string|null $body
 * @property array<string, mixed>|null $meta
 * @property int|null $acknowledged_by
 * @property CarbonImmutable|null $acknowledged_at
 * @property CarbonImmutable $created_at
 * @property-read Brand|null $brand
 * @property-read Branch|null $branch
 * @property-read Driver|null $driver
 * @property-read Order|null $order
 * @property-read User|null $acknowledger
 */
class ControlTowerAlert extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kind' => AlertKind::class,
            'severity' => AlertSeverity::class,
            'meta' => 'array',
            'acknowledged_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function isAcknowledged(): bool
    {
        return $this->acknowledged_at !== null;
    }

    public function localizedTitle(?string $locale = null): string
    {
        return $this->text('title', $locale) ?? $this->title;
    }

    public function localizedBody(?string $locale = null): ?string
    {
        return $this->text('body', $locale) ?? $this->body;
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class)->withoutGlobalScopes();
    }

    /** @return BelongsTo<User, $this> */
    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by');
    }

    private function text(string $part, ?string $locale): ?string
    {
        $key = 'control_tower.alerts.'.$this->kind->value.'.'.$part;
        $replace = $this->meta['replace'] ?? null;
        if (! is_array($replace) || ! trans()->has($key, $locale)) {
            return null;
        }

        $replace = array_map(static fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $replace);
        if ($this->branch_id !== null && $this->branch !== null) {
            $replace['branch'] = $this->branch->localized('name', $locale);
        }

        $text = __($key, $replace, $locale);

        return is_string($text) ? $text : null;
    }
}
