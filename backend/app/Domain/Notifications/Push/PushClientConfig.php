<?php

namespace App\Domain\Notifications\Push;

use App\Domain\Identity\Enums\ClientApp;

/**
 * The public Firebase values an app starts push with (GET /push-config):
 * the web app's for browsers, each phone app's own Android app ID for
 * Android. None of them is a secret: Firebase puts the same values in every
 * app it builds. Push is off for an app until all of them are known.
 */
final class PushClientConfig
{
    /**
     * @return array{enabled: bool, api_key?: string, app_id?: string, sender_id?: string, project_id?: string, vapid_key?: string}
     */
    public function for(ClientApp $app, string $platform): array
    {
        if (config('platform.push.driver') !== 'fcm') {
            return ['enabled' => false];
        }

        $values = $platform === 'android' ? $this->android($app) : $this->web();

        foreach (['api_key', 'app_id', 'sender_id', 'project_id'] as $key) {
            if ($values[$key] === '') {
                return ['enabled' => false];
            }
        }

        return ['enabled' => true, ...$values];
    }

    /**
     * @return array{api_key: string, app_id: string, sender_id: string, project_id: string, vapid_key: string}
     */
    private function web(): array
    {
        return [
            'api_key' => self::text('platform.push.web.api_key'),
            'app_id' => self::text('platform.push.web.app_id'),
            'sender_id' => self::text('platform.push.web.sender_id'),
            'project_id' => self::text('platform.push.web.project_id') ?: self::text('platform.push.fcm.project_id'),
            'vapid_key' => self::text('platform.push.web.vapid_key'),
        ];
    }

    /**
     * @return array{api_key: string, app_id: string, sender_id: string, project_id: string, vapid_key: string}
     */
    private function android(ClientApp $app): array
    {
        $appId = self::text('platform.push.android.apps.'.$app->value);

        // An Android app ID is 1:<sender ID>:android:<hash>.
        $parts = explode(':', $appId);
        $sender = count($parts) === 4 && $parts[2] === 'android' ? $parts[1] : '';

        return [
            'api_key' => self::text('platform.push.android.api_key') ?: self::text('platform.push.web.api_key'),
            'app_id' => $sender === '' ? '' : $appId,
            'sender_id' => $sender,
            'project_id' => self::text('platform.push.fcm.project_id') ?: self::text('platform.push.web.project_id'),
            'vapid_key' => '',
        ];
    }

    private static function text(string $key): string
    {
        $value = config($key);

        return is_string($value) ? trim($value) : '';
    }
}
