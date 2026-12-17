<?php

namespace App\Domain\Notifications\WhatsApp\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Someone who has messaged the business number. Holds what decides whether and how we
 * may answer: the free service window (last inbound, click-to-WhatsApp ad entry), the
 * opt-out, and the language they write in.
 *
 * @property int $id
 * @property string $phone E.164 with the leading +
 * @property string $wa_id WhatsApp's id for the number (digits, no +)
 * @property string|null $profile_name
 * @property int|null $user_id
 * @property string|null $locale
 * @property CarbonImmutable|null $last_inbound_at
 * @property CarbonImmutable|null $ctwa_entry_at
 * @property CarbonImmutable|null $last_menu_at
 * @property CarbonImmutable|null $opted_out_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read User|null $user
 */
class WhatsAppContact extends Model
{
    protected $table = 'whatsapp_contacts';

    protected $fillable = [
        'phone', 'wa_id', 'profile_name', 'user_id', 'locale', 'last_inbound_at', 'ctwa_entry_at',
        'last_menu_at', 'opted_out_at',
    ];

    protected function casts(): array
    {
        return [
            'last_inbound_at' => 'immutable_datetime',
            'ctwa_entry_at' => 'immutable_datetime',
            'last_menu_at' => 'immutable_datetime',
            'opted_out_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function isOptedOut(): bool
    {
        return $this->opted_out_at !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<WhatsAppInboundMessage, $this> */
    public function inboundMessages(): HasMany
    {
        return $this->hasMany(WhatsAppInboundMessage::class, 'whatsapp_contact_id');
    }
}
