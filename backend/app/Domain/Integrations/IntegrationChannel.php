<?php

namespace App\Domain\Integrations;

use Filament\Support\Icons\Heroicon;

/**
 * What a provider is for. One provider per channel is active at a time.
 */
enum IntegrationChannel: string
{
    case Email = 'email';
    case Push = 'push';
    case Sms = 'sms';
    case WhatsApp = 'whatsapp';
    case Maps = 'maps';

    public function label(): string
    {
        return __('integrations.channels.'.$this->value);
    }

    public function icon(): Heroicon
    {
        return match ($this) {
            self::Email => Heroicon::OutlinedEnvelope,
            self::Push => Heroicon::OutlinedBellAlert,
            self::Sms => Heroicon::OutlinedDevicePhoneMobile,
            self::WhatsApp => Heroicon::OutlinedChatBubbleLeftRight,
            self::Maps => Heroicon::OutlinedMap,
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $channel) {
            if (IntegrationDrivers::forChannel($channel) !== []) {
                $options[$channel->value] = $channel->label();
            }
        }

        return $options;
    }
}
