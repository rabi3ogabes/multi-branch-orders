<?php

namespace App\Domain\Identity\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A signed-in app install that can receive push notifications.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $token_id
 * @property string $fcm_token
 * @property string $platform
 * @property string $app
 * @property string|null $app_version
 * @property string|null $locale
 * @property CarbonImmutable|null $last_seen_at
 * @property-read User $user
 */
class Device extends Model
{
    protected $fillable = ['user_id', 'token_id', 'fcm_token', 'platform', 'app', 'app_version', 'locale', 'last_seen_at'];

    protected $hidden = ['fcm_token'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
