<?php

namespace App\Domain\Notifications\Models;

use App\Domain\Identity\Models\Device;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One FCM topic a device token is subscribed to (brand_12, area_34). Rows go
 * with their device, so pruned or re-owned tokens leave no stale membership.
 *
 * @property int $id
 * @property int $device_id
 * @property string $topic
 * @property CarbonImmutable|null $created_at
 * @property-read Device $device
 */
class DeviceTopic extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['device_id', 'topic'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
