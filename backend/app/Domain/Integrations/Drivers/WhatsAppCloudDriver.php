<?php

namespace App\Domain\Integrations\Drivers;

use App\Domain\Integrations\CheckResult;
use App\Domain\Integrations\Field;
use App\Domain\Integrations\IntegrationChannel;
use App\Domain\Integrations\SignInCodes;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * WhatsApp through Meta's official Cloud API: order updates, login codes and
 * ordering by chat.
 */
final class WhatsAppCloudDriver implements IntegrationDriver
{
    public const string KEY = 'whatsapp_cloud';

    public function key(): string
    {
        return self::KEY;
    }

    public function channel(): IntegrationChannel
    {
        return IntegrationChannel::WhatsApp;
    }

    public function fields(): array
    {
        return [
            new Field('phone_number_id', required: true, help: true),
            new Field('business_account_id', required: true, help: true),
            new Field('access_token', Field::SECRET, required: true, help: true),
            new Field('app_secret', Field::SECRET, help: true),
            new Field('verify_token', Field::SECRET, help: true),
            new Field('display_number', help: true),
            new Field('api_version', default: 'v23.0'),
        ];
    }

    public function config(array $settings): array
    {
        return [
            'whatsapp.driver' => 'cloud',
            'whatsapp.cloud.phone_number_id' => (string) ($settings['phone_number_id'] ?? ''),
            'whatsapp.cloud.business_account_id' => (string) ($settings['business_account_id'] ?? ''),
            'whatsapp.cloud.access_token' => (string) ($settings['access_token'] ?? ''),
            'whatsapp.cloud.app_secret' => $settings['app_secret'] ?? null,
            'whatsapp.cloud.verify_token' => $settings['verify_token'] ?? null,
            'whatsapp.cloud.api_version' => filled($settings['api_version'] ?? null) ? (string) $settings['api_version'] : 'v23.0',
            'whatsapp.display_number' => $settings['display_number'] ?? null,
            ...(($settings[SignInCodes::SETTING] ?? false) === true ? ['platform.otp.driver' => 'whatsapp'] : []),
        ];
    }

    public function check(array $settings, ?string $recipient = null): CheckResult
    {
        $version = filled($settings['api_version'] ?? null) ? (string) $settings['api_version'] : 'v23.0';
        $url = rtrim((string) config('whatsapp.cloud.graph_url', 'https://graph.facebook.com'), '/')
            .'/'.$version.'/'.rawurlencode((string) ($settings['phone_number_id'] ?? ''));

        try {
            $response = Http::withToken((string) ($settings['access_token'] ?? ''))->acceptJson()->timeout(10)
                ->get($url, ['fields' => 'display_phone_number,verified_name']);
        } catch (Throwable $e) {
            return CheckResult::failed(__('integrations.check.failed', ['reason' => $e->getMessage()]));
        }

        if (! $response->successful()) {
            $reason = $response->json('error.message') ?? 'HTTP '.$response->status();

            return CheckResult::failed(__('integrations.check.failed', ['reason' => $reason]));
        }

        return CheckResult::ok(__('integrations.check.whatsapp_ok', [
            'name' => (string) $response->json('verified_name', '—'),
            'number' => (string) $response->json('display_phone_number', '—'),
        ]));
    }

    public function checkNeedsRecipient(): bool
    {
        return false;
    }
}
