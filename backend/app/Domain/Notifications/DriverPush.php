<?php

namespace App\Domain\Notifications;

use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushSender;

/**
 * High-priority data pushes to a driver's driver-app devices: a new offer,
 * a trip taken away, a trip changed by someone else. One message per
 * device language; tokens FCM reports as gone are removed.
 */
final class DriverPush
{
    public const OFFER = 'driver.offer';

    public const TRIP_WITHDRAWN = 'driver.trip_withdrawn';

    public const TRIP_UPDATED = 'driver.trip_updated';

    public function __construct(private readonly PushSender $sender) {}

    /**
     * @param  array<string, string>  $data  every value a string (FCM data)
     * @param  array<string, string|int>  $replace  for the title and body
     */
    public function send(int $userId, string $type, array $data, array $replace = []): void
    {
        $devices = Device::query()
            ->where('user_id', $userId)
            ->where('app', ClientApp::Driver->value)
            ->get(['id', 'fcm_token', 'locale']);
        if ($devices->isEmpty()) {
            return;
        }

        foreach ($devices->groupBy(fn (Device $d) => in_array($d->locale, ['ar', 'en'], true) ? $d->locale : 'ar') as $locale => $group) {
            $message = $this->message($type, $data, $replace, (string) $locale);
            $tokens = array_values($group->pluck('fcm_token')->map(fn (mixed $t): string => (string) $t)->all());

            $gone = $this->sender->send($message, $tokens);
            if ($gone !== []) {
                Device::query()->whereIn('fcm_token', $gone)->delete();
            }
        }
    }

    /**
     * @param  array<string, string>  $data
     * @param  array<string, string|int>  $replace
     */
    public function message(string $type, array $data, array $replace, string $locale): PushMessage
    {
        $key = match ($type) {
            self::OFFER => 'offer',
            self::TRIP_WITHDRAWN => 'trip_withdrawn',
            default => 'trip_updated',
        };

        return new PushMessage([
            'type' => $type,
            ...$data,
            'title' => __('driver.push.'.$key.'_title', $replace, $locale),
            'body' => __('driver.push.'.$key.'_body', $replace, $locale),
        ]);
    }
}
