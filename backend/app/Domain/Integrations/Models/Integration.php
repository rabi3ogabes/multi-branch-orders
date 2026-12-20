<?php

namespace App\Domain\Integrations\Models;

use App\Domain\Integrations\Drivers\IntegrationDriver;
use App\Domain\Integrations\IntegrationChannel;
use App\Domain\Integrations\IntegrationDrivers;
use App\Domain\Integrations\Integrations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A provider HQ added in the admin: its settings (encrypted) and whether it
 * is the one in use for its channel. While active, its settings replace the
 * server's own for that channel.
 *
 * @property int $id
 * @property IntegrationChannel $channel
 * @property string $driver
 * @property string $name
 * @property array<string, mixed> $settings
 * @property bool $is_active
 * @property Carbon|null $checked_at
 * @property bool|null $check_ok
 * @property string|null $check_message
 */
class Integration extends Model
{
    protected $fillable = ['channel', 'driver', 'name', 'settings', 'is_active'];

    protected $attributes = ['is_active' => false];

    protected function casts(): array
    {
        return [
            'channel' => IntegrationChannel::class,
            'settings' => 'encrypted:array',
            'is_active' => 'boolean',
            'checked_at' => 'datetime',
            'check_ok' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // One active provider per channel: switching one on switches the others off.
        static::saved(function (Integration $integration): void {
            if ($integration->is_active) {
                static::query()
                    ->where('channel', $integration->channel->value)
                    ->whereKeyNot($integration->getKey())
                    ->where('is_active', true)
                    ->update(['is_active' => false]);
            }
            Integrations::flush();
        });
        static::deleted(fn () => Integrations::flush());
    }

    public function driverInstance(): ?IntegrationDriver
    {
        return IntegrationDrivers::find($this->driver);
    }
}
