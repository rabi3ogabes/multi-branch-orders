<?php

namespace App\Domain\Integrations\Drivers;

use App\Domain\Integrations\CheckResult;
use App\Domain\Integrations\Field;
use App\Domain\Integrations\IntegrationChannel;
use App\Domain\Notifications\Push\FcmPushSender;
use Illuminate\Contracts\Cache\Repository as Cache;
use Throwable;

/**
 * Push to the apps and the browser through Firebase Cloud Messaging. The
 * service account (a secret) sends; the web values are the public Firebase
 * web-app settings the customer web app needs for browser push.
 */
final class FirebaseDriver implements IntegrationDriver
{
    public function __construct(private readonly Cache $cache) {}

    public function key(): string
    {
        return 'fcm';
    }

    public function channel(): IntegrationChannel
    {
        return IntegrationChannel::Push;
    }

    public function fields(): array
    {
        return [
            new Field('service_account', Field::SECRET_BLOCK, required: true, help: true),
            new Field('web_api_key', help: true),
            new Field('web_sender_id'),
            new Field('web_app_id'),
            new Field('web_vapid_key', help: true),
            new Field('android_app_customer', help: true),
            new Field('android_app_restaurant'),
            new Field('android_app_driver'),
            new Field('android_api_key', help: true),
        ];
    }

    public function config(array $settings): array
    {
        $json = (string) ($settings['service_account'] ?? '');
        $project = self::projectId($json);

        return [
            'platform.push.driver' => 'fcm',
            'platform.push.fcm.project_id' => $project,
            'platform.push.fcm.credentials' => $json,
            'platform.push.web.api_key' => $settings['web_api_key'] ?? null,
            'platform.push.web.project_id' => filled($settings['web_api_key'] ?? null) ? $project : null,
            'platform.push.web.sender_id' => $settings['web_sender_id'] ?? null,
            'platform.push.web.app_id' => $settings['web_app_id'] ?? null,
            'platform.push.web.vapid_key' => $settings['web_vapid_key'] ?? null,
            'platform.push.android.api_key' => $settings['android_api_key'] ?? null,
            'platform.push.android.apps.customer' => $settings['android_app_customer'] ?? null,
            'platform.push.android.apps.restaurant' => $settings['android_app_restaurant'] ?? null,
            'platform.push.android.apps.driver' => $settings['android_app_driver'] ?? null,
        ];
    }

    public function check(array $settings, ?string $recipient = null): CheckResult
    {
        $json = (string) ($settings['service_account'] ?? '');
        $project = self::projectId($json);
        if ($project === null) {
            return CheckResult::failed(__('integrations.check.fcm_json'));
        }

        try {
            (new FcmPushSender($this->cache, $project, $json))->verify();
        } catch (Throwable $e) {
            return CheckResult::failed(__('integrations.check.failed', ['reason' => $e->getMessage()]));
        }

        return CheckResult::ok(__('integrations.check.fcm_ok', ['project' => $project]));
    }

    public function checkNeedsRecipient(): bool
    {
        return false;
    }

    /** The Firebase project of a service-account JSON, or null when it isn't one. */
    public static function projectId(string $json): ?string
    {
        $data = json_decode($json, true);
        if (! is_array($data) || ! is_string($data['client_email'] ?? null) || ! is_string($data['private_key'] ?? null)) {
            return null;
        }
        $project = $data['project_id'] ?? null;

        return is_string($project) && $project !== '' ? $project : null;
    }
}
