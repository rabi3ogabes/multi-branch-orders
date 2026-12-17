<?php

namespace App\Domain\Notifications\WhatsApp\Models;

use App\Domain\Branches\Models\Brand;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single-use, short-lived sign-in link sent on WhatsApp. Only the SHA-256 of the
 * token is stored.
 *
 * @property int $id
 * @property string $token_hash
 * @property string $phone
 * @property int $user_id
 * @property int|null $brand_id
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $used_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User $user
 * @property-read Brand|null $brand
 */
class WhatsAppLinkToken extends Model
{
    protected $table = 'whatsapp_link_tokens';

    protected $fillable = ['token_hash', 'phone', 'user_id', 'brand_id', 'expires_at', 'used_at'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'immutable_datetime',
            'used_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Brand, $this> */
    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }
}
