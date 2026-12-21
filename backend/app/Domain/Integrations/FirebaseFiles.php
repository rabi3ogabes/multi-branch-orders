<?php

namespace App\Domain\Integrations;

use App\Domain\Integrations\Drivers\FirebaseDriver;

/**
 * Reads the files Firebase hands out and turns each into the Push provider's
 * settings, so the admin uploads files instead of copying values one by one:
 *
 *  - the service account key (Project settings → Service accounts),
 *  - google-services.json (an Android app; one file lists every Android app
 *    of the project, matched to ours by package name),
 *  - the web app's firebaseConfig snippet (as a .js, .json or .txt file),
 *  - GoogleService-Info.plist (an Apple app): recognised, but the iPhone apps
 *    are not built yet, so nothing is filled from it.
 */
final class FirebaseFiles
{
    /** Our Android package for each app; flutter create --org com.multibrand. */
    public const ANDROID_PACKAGES = [
        'com.multibrand.customer' => 'android_app_customer',
        'com.multibrand.restaurant' => 'android_app_restaurant',
        'com.multibrand.driver' => 'android_app_driver',
    ];

    public const SERVICE_ACCOUNT = 'service_account';

    public const ANDROID = 'android';

    public const WEB = 'web';

    public const APPLE = 'apple';

    /**
     * What one file is and the settings it fills.
     *
     * @return array{kind: ?string, values: array<string, string>}
     */
    public static function read(string $contents): array
    {
        $contents = trim(preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents);
        $json = json_decode($contents, true);

        if (is_array($json) && FirebaseDriver::projectId($contents) !== null && ($json['type'] ?? null) === 'service_account') {
            return ['kind' => self::SERVICE_ACCOUNT, 'values' => ['service_account' => $contents]];
        }

        if (is_array($json) && is_array($json['project_info'] ?? null) && is_array($json['client'] ?? null)) {
            return ['kind' => self::ANDROID, 'values' => self::android($json)];
        }

        if (str_contains($contents, '<plist') || str_contains($contents, 'GOOGLE_APP_ID')) {
            return ['kind' => self::APPLE, 'values' => []];
        }

        $web = self::web($contents);
        if ($web !== []) {
            return ['kind' => self::WEB, 'values' => $web];
        }

        return ['kind' => null, 'values' => []];
    }

    /**
     * @param  array<mixed>  $json
     * @return array<string, string>
     */
    private static function android(array $json): array
    {
        $values = [];
        $sender = $json['project_info']['project_number'] ?? null;
        if (is_string($sender) && $sender !== '') {
            $values['web_sender_id'] = $sender;
        }

        foreach ($json['client'] as $client) {
            if (! is_array($client)) {
                continue;
            }
            $appId = $client['client_info']['mobilesdk_app_id'] ?? null;
            $package = $client['client_info']['android_client_info']['package_name'] ?? null;
            $field = is_string($package) ? (self::ANDROID_PACKAGES[$package] ?? null) : null;
            if ($field === null || ! is_string($appId) || $appId === '') {
                continue;
            }
            $values[$field] = $appId;

            $key = $client['api_key'][0]['current_key'] ?? null;
            if (is_string($key) && $key !== '' && ! isset($values['android_api_key'])) {
                $values['android_api_key'] = $key;
            }
        }

        return $values;
    }

    /**
     * The web app's config: `const firebaseConfig = { apiKey: "…", … }` as
     * Firebase shows it, or the same keys as JSON.
     *
     * @return array<string, string>
     */
    private static function web(string $contents): array
    {
        $pick = function (string $key) use ($contents): ?string {
            return preg_match('/["\']?'.$key.'["\']?\s*:\s*["\']([^"\']+)["\']/', $contents, $m) === 1 ? $m[1] : null;
        };

        $appId = $pick('appId');
        if ($appId === null || ! str_contains($appId, ':web:')) {
            return [];
        }

        return array_filter([
            'web_app_id' => $appId,
            'web_api_key' => $pick('apiKey'),
            'web_sender_id' => $pick('messagingSenderId'),
        ], fn (?string $value) => $value !== null && $value !== '');
    }
}
