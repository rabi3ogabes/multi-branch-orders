<?php

namespace App\Domain\Notifications\WhatsApp\Models;

use App\Domain\Notifications\Enums\MessageCategory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A message template as Meta has it, synced by `whatsapp:sync-templates`. Read-only here
 * except `enabled`, which lets HQ stop the platform from using one.
 *
 * @property int $id
 * @property string|null $meta_id
 * @property string $name
 * @property string $language e.g. en, en_US, ar
 * @property string $category UTILITY | MARKETING | AUTHENTICATION
 * @property string $status APPROVED | PENDING | REJECTED | PAUSED | DISABLED | DELETED …
 * @property list<array<string, mixed>> $components
 * @property int $body_param_count
 * @property bool $enabled
 * @property CarbonImmutable|null $synced_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class WhatsAppTemplate extends Model
{
    public const string APPROVED = 'APPROVED';

    protected $table = 'whatsapp_templates';

    protected $fillable = [
        'meta_id', 'name', 'language', 'category', 'status', 'components', 'body_param_count',
        'enabled', 'synced_at',
    ];

    protected $attributes = ['enabled' => true];

    protected function casts(): array
    {
        return [
            'components' => 'array',
            'body_param_count' => 'integer',
            'enabled' => 'boolean',
            'synced_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * Templates the platform may send.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUsable(Builder $query): void
    {
        $query->where('status', self::APPROVED)->where('enabled', true);
    }

    public function messageCategory(): MessageCategory
    {
        return MessageCategory::tryFrom(strtolower($this->category)) ?? MessageCategory::Utility;
    }

    /** The text of the BODY component, with its {{n}} placeholders. */
    public function bodyText(): ?string
    {
        foreach ($this->components as $component) {
            if (strtoupper((string) ($component['type'] ?? '')) === 'BODY') {
                return isset($component['text']) && is_string($component['text']) ? $component['text'] : null;
            }
        }

        return null;
    }

    /**
     * How many {{n}} values a BODY text needs (positional; named {{name}} params count too).
     */
    public static function countBodyParams(?string $text): int
    {
        if ($text === null || $text === '') {
            return 0;
        }

        preg_match_all('/\{\{\s*([A-Za-z0-9_]+)\s*\}\}/', $text, $matches);

        return count(array_unique($matches[1]));
    }
}
