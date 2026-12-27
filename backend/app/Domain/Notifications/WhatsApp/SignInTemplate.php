<?php

namespace App\Domain\Notifications\WhatsApp;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * The message that carries a sign-in code: an AUTHENTICATION template in
 * Arabic and English, whose wording Meta writes itself ("123456 is your
 * verification code"). Asks Meta how far its approval is, and creates it.
 *
 * Works on a provider's own settings, so it can be prepared before that
 * provider is switched on.
 */
final class SignInTemplate
{
    /** The languages WhatsAppOtpSender sends in. */
    public const array LANGUAGES = ['ar', 'en'];

    public const string APPROVED = 'APPROVED';

    public const string MISSING = 'MISSING';

    private const string REJECTED = 'REJECTED';

    public function __construct(private readonly Http $http) {}

    public static function name(): string
    {
        return (string) config('platform.otp.whatsapp_template', 'otp_code');
    }

    /**
     * @param  array<string, string>  $statuses
     */
    public static function ready(array $statuses): bool
    {
        return array_all(self::LANGUAGES, fn (string $language): bool => ($statuses[$language] ?? null) === self::APPROVED);
    }

    /**
     * Meta's status for each language, MISSING when there is no such template.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, string>
     *
     * @throws RuntimeException when Meta cannot be reached or refuses
     */
    public function statuses(array $settings): array
    {
        $response = $this->ask($settings, fn (PendingRequest $request, string $account) => $request->get($account.'/message_templates', [
            'name' => self::name(),
            'fields' => 'name,language,status,category',
            'limit' => 100,
        ]));

        $statuses = array_fill_keys(self::LANGUAGES, self::MISSING);
        foreach ((array) $response->json('data', []) as $template) {
            // Meta matches the name loosely, and only this category can carry a code.
            if (is_array($template)
                && ($template['name'] ?? null) === self::name()
                && strtoupper((string) ($template['category'] ?? '')) === 'AUTHENTICATION'
                && array_key_exists((string) ($template['language'] ?? ''), $statuses)) {
                $statuses[(string) $template['language']] = strtoupper((string) ($template['status'] ?? 'PENDING'));
            }
        }

        return $statuses;
    }

    /**
     * Creates the languages that are missing or were rejected. The others are
     * left alone: sending an approved template again puts it back in review,
     * and nobody could sign in meanwhile.
     *
     * @param  array<string, mixed>  $settings
     * @return array<string, string> the statuses afterwards
     *
     * @throws RuntimeException when Meta cannot be reached or refuses
     */
    public function create(array $settings): array
    {
        $statuses = $this->statuses($settings);
        $wanted = array_keys(array_filter($statuses, fn (string $status): bool => in_array($status, [self::MISSING, self::REJECTED], true)));
        if ($wanted === []) {
            return $statuses;
        }

        $response = $this->ask($settings, fn (PendingRequest $request, string $account) => $request->post($account.'/upsert_message_templates', [
            'name' => self::name(),
            'languages' => $wanted,
            'category' => 'AUTHENTICATION',
            'components' => [
                ['type' => 'BODY', 'add_security_recommendation' => true],
                ['type' => 'FOOTER', 'code_expiration_minutes' => max(1, intdiv((int) config('platform.otp.ttl_seconds', 300), 60))],
                ['type' => 'BUTTONS', 'buttons' => [['type' => 'OTP', 'otp_type' => 'COPY_CODE']]],
            ],
        ]));

        foreach ($wanted as $language) {
            $statuses[$language] = 'PENDING';
        }
        foreach ((array) $response->json('data', []) as $template) {
            if (is_array($template) && in_array($template['language'] ?? null, $wanted, true)) {
                $statuses[(string) $template['language']] = strtoupper((string) ($template['status'] ?? 'PENDING'));
            }
        }

        return $statuses;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  callable(PendingRequest, string): Response  $call
     */
    private function ask(array $settings, callable $call): Response
    {
        $version = filled($settings['api_version'] ?? null) ? (string) $settings['api_version'] : 'v23.0';
        $account = rtrim((string) config('whatsapp.cloud.graph_url', 'https://graph.facebook.com'), '/')
            .'/'.$version.'/'.rawurlencode((string) ($settings['business_account_id'] ?? ''));

        try {
            $response = $call($this->http->withToken((string) ($settings['access_token'] ?? ''))->acceptJson()->timeout(10), $account);
        } catch (ConnectionException $e) {
            throw new RuntimeException($e->getMessage(), previous: $e);
        }

        if ($response->failed()) {
            $reason = $response->json('error.error_user_msg') ?? $response->json('error.message');
            throw new RuntimeException(is_string($reason) && $reason !== '' ? $reason : 'HTTP '.$response->status());
        }

        return $response;
    }
}
