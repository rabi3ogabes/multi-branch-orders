<?php

namespace App\Domain\Notifications\WhatsApp\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message a customer sent, recorded once by its WhatsApp id so webhook retries are
 * ignored.
 *
 * @property int $id
 * @property string $wa_message_id
 * @property int $whatsapp_contact_id
 * @property string $type text | interactive | button | image | location …
 * @property string|null $body the text, or the id of the button or list row picked
 * @property array<string, mixed>|null $meta
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read WhatsAppContact $contact
 */
class WhatsAppInboundMessage extends Model
{
    protected $table = 'whatsapp_inbound_messages';

    protected $fillable = ['wa_message_id', 'whatsapp_contact_id', 'type', 'body', 'meta', 'received_at'];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'received_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<WhatsAppContact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(WhatsAppContact::class, 'whatsapp_contact_id');
    }
}
