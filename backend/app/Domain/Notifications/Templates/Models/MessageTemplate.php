<?php

namespace App\Domain\Notifications\Templates\Models;

use App\Domain\Notifications\Templates\MessageEvent;
use App\Domain\Notifications\Templates\MessageEvents;
use App\Domain\Notifications\Templates\TemplateOverrides;
use Illuminate\Database\Eloquent\Model;

/**
 * HQ's own wording for one message, in English and Arabic. A line left
 * empty, or the whole template switched off or deleted, falls back to the
 * wording Sufra ships with.
 *
 * @property int $id
 * @property string $event
 * @property array<string, array<string, string|null>> $lines locale => line => text in {placeholder} form
 * @property bool $is_active
 */
class MessageTemplate extends Model
{
    protected $fillable = ['event', 'lines', 'is_active'];

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'lines' => 'array',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => TemplateOverrides::flush());
        static::deleted(fn () => TemplateOverrides::flush());
    }

    public function messageEvent(): ?MessageEvent
    {
        return MessageEvents::find($this->event);
    }
}
