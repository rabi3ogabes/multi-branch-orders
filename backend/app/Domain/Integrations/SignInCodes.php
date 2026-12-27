<?php

namespace App\Domain\Integrations;

use App\Domain\Demo\DemoAccounts;
use App\Domain\Identity\Otp\OtpChannel;
use App\Domain\Identity\Otp\PhoneNumber;
use App\Domain\Identity\Otp\WhatsAppOtpSender;
use App\Domain\Integrations\Drivers\WhatsAppCloudDriver;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Notifications\WhatsApp\CloudWhatsAppGateway;
use App\Domain\Notifications\WhatsApp\SignInTemplate;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

/**
 * Moves the sign-in codes to a WhatsApp provider, one press at a time: get the
 * message approved by Meta, send a test code, then switch over once that code
 * has been typed back in.
 *
 * The typed code matters. Meta answers "accepted" to messages it later drops
 * (no payment method on the account, for one), and once codes go by WhatsApp a
 * message that never arrives is a customer who cannot sign in.
 */
final class SignInCodes
{
    /** Where a provider's settings say it carries the codes. */
    public const string SETTING = 'sign_in_codes';

    private const int TEST_MINUTES = 10;

    public function __construct(private readonly SignInTemplate $template, private readonly Http $http) {}

    public static function supports(Integration $integration): bool
    {
        return $integration->driver === WhatsAppCloudDriver::KEY;
    }

    public static function on(Integration $integration): bool
    {
        return self::supports($integration) && ($integration->settings[self::SETTING] ?? false) === true;
    }

    /** Whether a test code is out and waiting to be typed in. */
    public static function awaitingCode(Integration $integration): bool
    {
        return self::test($integration) !== null;
    }

    /** The number the waiting test code went to. */
    public static function testPhone(Integration $integration): ?string
    {
        return self::test($integration)['phone'] ?? null;
    }

    /**
     * Gets the message approved if it isn't yet; once it is, sends a test code.
     */
    public function prepare(Integration $integration, string $phone): SignInCodesStep
    {
        $to = PhoneNumber::normalize($phone);
        if ($to === null) {
            return SignInCodesStep::failed(__('integrations.sign_in.bad_phone'));
        }
        if (DemoAccounts::isDemoPhone($to)) {
            return SignInCodesStep::failed(__('integrations.sign_in.demo_phone'));
        }

        try {
            $statuses = $this->template->statuses($integration->settings);
            if (! SignInTemplate::ready($statuses)) {
                $statuses = $this->template->create($integration->settings);
            }
            if (! SignInTemplate::ready($statuses)) {
                return SignInCodesStep::waiting(__('integrations.sign_in.not_approved', ['statuses' => self::describe($statuses)]));
            }

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $this->sender($integration)->send($to, $code, OtpChannel::WhatsApp, app()->getLocale());
        } catch (RuntimeException $e) {
            return SignInCodesStep::failed(__('integrations.check.failed', ['reason' => $e->getMessage()]));
        }

        Cache::put(self::key($integration), ['phone' => $to, 'hash' => self::hash($integration, $code)], now()->addMinutes(self::TEST_MINUTES));

        return SignInCodesStep::codeSent(__('integrations.sign_in.sent', ['to' => $to]));
    }

    /**
     * The code arrived: from now on this provider is in use and carries them.
     */
    public function confirm(Integration $integration, string $code): SignInCodesStep
    {
        $test = self::test($integration);
        if ($test === null) {
            return SignInCodesStep::failed(__('integrations.sign_in.expired'));
        }
        if (! hash_equals($test['hash'], self::hash($integration, PhoneNumber::digits($code)))) {
            return SignInCodesStep::failed(__('integrations.sign_in.wrong_code'));
        }

        Cache::forget(self::key($integration));
        $integration->update([
            'is_active' => true,
            'settings' => [...$integration->settings, self::SETTING => true],
        ]);

        return SignInCodesStep::done(__('integrations.sign_in.on'));
    }

    /** Back to whatever the server is set to. The provider stays in use. */
    public function stop(Integration $integration): SignInCodesStep
    {
        $integration->update(['settings' => [...$integration->settings, self::SETTING => false]]);

        return SignInCodesStep::done(__('integrations.sign_in.off'));
    }

    private function sender(Integration $integration): WhatsAppOtpSender
    {
        // The provider's own settings: it may not be the one in use yet.
        $settings = (new WhatsAppCloudDriver)->config($integration->settings);

        return new WhatsAppOtpSender(new CloudWhatsAppGateway(
            $this->http,
            (string) config('whatsapp.cloud.graph_url'),
            (string) $settings['whatsapp.cloud.api_version'],
            (string) $settings['whatsapp.cloud.phone_number_id'],
            (string) $settings['whatsapp.cloud.access_token'],
            (int) config('whatsapp.cloud.timeout', 10),
        ), SignInTemplate::name());
    }

    /**
     * @param  array<string, string>  $statuses
     */
    private static function describe(array $statuses): string
    {
        $lines = [];
        foreach ($statuses as $language => $status) {
            $key = 'integrations.sign_in.statuses.'.strtolower($status);
            $label = __($key);
            $lines[] = __('integrations.sign_in.languages.'.$language).': '.(is_string($label) && $label !== $key ? $label : $status);
        }

        return implode(app()->getLocale() === 'ar' ? '، ' : ', ', $lines);
    }

    /** @return array{phone: string, hash: string}|null */
    private static function test(Integration $integration): ?array
    {
        $test = Cache::get(self::key($integration));

        return is_array($test) && is_string($test['phone'] ?? null) && is_string($test['hash'] ?? null)
            ? ['phone' => $test['phone'], 'hash' => $test['hash']]
            : null;
    }

    private static function key(Integration $integration): string
    {
        return 'integrations.sign_in_test.'.$integration->id;
    }

    private static function hash(Integration $integration, string $code): string
    {
        return hash_hmac('sha256', $integration->id.'|'.$code, (string) config('app.key'));
    }
}
