<?php

namespace App\Domain\Notifications\Templates;

/**
 * Every message HQ can reword. Their text is used by every channel the
 * message goes out on: push, e-mail, WhatsApp service replies and SMS.
 * (Meta-approved WhatsApp templates are worded in Meta, not here.)
 */
final class MessageEvents
{
    private const ORDER = ['code', 'brand', 'branch', 'time'];

    /** @return list<MessageEvent> */
    public static function all(): array
    {
        return [
            new MessageEvent('order.accepted', 'customer', [
                'title' => 'order.accepted_title',
                'body_delivery' => 'order.accepted_body_delivery',
                'body_pickup' => 'order.accepted_body_pickup',
                'body_drive_thru' => 'order.accepted_body_drive_thru',
            ], self::ORDER),
            self::pair('order.on_the_way', 'customer', self::ORDER),
            self::pair('order.arrived', 'customer', self::ORDER),
            self::pair('order.delivered', 'customer', self::ORDER),
            self::pair('order.ready', 'customer', self::ORDER),
            self::pair('order.ready_drive_thru', 'customer', self::ORDER),
            self::pair('order.cancelled', 'customer', self::ORDER),
            self::pair('order.failed', 'customer', self::ORDER),
            self::pair('order.rerouted', 'customer', self::ORDER),
            self::pair('manager.unaccepted', 'manager', ['code', 'branch', 'minutes']),
            self::pair('manager.sla_breach', 'manager', ['code', 'branch', 'minutes']),
            self::pair('manager.car_waiting', 'manager', ['code', 'branch', 'minutes']),
            self::pair('manager.late_delivery', 'manager', ['code', 'branch', 'minutes']),
            self::pair('manager.low_rating', 'manager', ['code', 'branch', 'stars', 'comment']),
            self::pair('manager.summary', 'manager', ['branch', 'date', 'orders', 'revenue', 'cancelled']),
        ];
    }

    public static function find(?string $key): ?MessageEvent
    {
        foreach (self::all() as $event) {
            if ($event->key === $key) {
                return $event;
            }
        }

        return null;
    }

    /** @return array<string, array<string, string>> who receives it => key => label */
    public static function options(): array
    {
        $options = [];
        foreach (self::all() as $event) {
            $options[$event->audienceLabel()][$event->key] = $event->label();
        }

        return $options;
    }

    /** ":code" (Laravel) to "{code}" (what HQ writes). */
    public static function toBraces(string $text): string
    {
        return (string) preg_replace('/:([a-z_]+)/', '{$1}', $text);
    }

    /** "{code}" (what HQ writes) to ":code" (Laravel). */
    public static function toColons(string $text): string
    {
        return (string) preg_replace('/\{([a-z_]+)\}/', ':$1', $text);
    }

    /** @return list<string> the {placeholders} [$text] uses */
    public static function placeholdersIn(string $text): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $matches);

        return array_values(array_unique($matches[1]));
    }

    /** @param  list<string>  $placeholders */
    private static function pair(string $key, string $audience, array $placeholders): MessageEvent
    {
        return new MessageEvent($key, $audience, [
            'title' => $key.'_title',
            'body' => $key.'_body',
        ], $placeholders);
    }
}
