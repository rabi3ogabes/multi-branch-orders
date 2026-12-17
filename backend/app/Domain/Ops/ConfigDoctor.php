<?php

namespace App\Domain\Ops;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Configuration checks behind `ops:doctor`. Each finding is an error (the
 * server must not run like this) or a warning (works, but worth fixing).
 * Findings name the setting, never its value, so the output is safe to
 * paste into a ticket.
 */
final class ConfigDoctor
{
    public const ERROR = 'error';

    public const WARNING = 'warning';

    public function __construct(private readonly Heartbeat $heartbeat) {}

    /**
     * @return list<array{level: string, check: string, message: string}>
     */
    public function diagnose(): array
    {
        $findings = [];
        $production = app()->isProduction();
        $add = function (string $level, string $check, string $message) use (&$findings): void {
            $findings[] = ['level' => $level, 'check' => $check, 'message' => $message];
        };

        if (trim((string) config('app.key')) === '') {
            $add(self::ERROR, 'APP_KEY', 'No application key: sessions, OTP hashes and encrypted columns cannot work. Run php artisan key:generate once and keep the key.');
        }

        $mailer = (string) config('mail.default');
        if ($mailer === 'smtp' && trim((string) config('mail.mailers.smtp.host')) === '') {
            $add(self::ERROR, 'MAIL_HOST', 'SMTP is the mailer but no host is set: report and alert e-mails will fail.');
        }
        $from = trim((string) config('mail.from.address'));
        if ($from === '' || str_ends_with($from, '@example.com')) {
            $add($production ? self::ERROR : self::WARNING, 'MAIL_FROM_ADDRESS', 'Set a real sender address for e-mails.');
        }

        if (config('whatsapp.driver') === 'cloud' && trim((string) config('whatsapp.cloud.app_secret')) === '') {
            $add(self::ERROR, 'WHATSAPP_APP_SECRET', 'WhatsApp Cloud is on but the app secret is empty: every webhook delivery is refused.');
        }
        if (config('platform.push.driver') === 'fcm' && (trim((string) config('platform.push.fcm.project_id')) === '' || trim((string) config('platform.push.fcm.credentials')) === '')) {
            $add(self::ERROR, 'FCM_CREDENTIALS', 'Push is set to Firebase but the project id or the service-account path is missing.');
        }

        if ($production) {
            if ((bool) config('app.debug')) {
                $add(self::ERROR, 'APP_DEBUG', 'Debug mode is on in production: error pages would show code, queries and environment.');
            }

            foreach ([
                'OTP_DRIVER' => [config('platform.otp.driver'), ['log', 'fake', 'array']],
                'PUSH_DRIVER' => [config('platform.push.driver'), ['log', 'fake', 'array']],
                'WHATSAPP_DRIVER' => [config('whatsapp.driver'), ['log', 'fake', 'array']],
                'PAYMENT_CARD_DRIVER' => [config('platform.payments.card_driver'), ['sandbox', 'fake']],
                'MAIL_MAILER' => [$mailer, ['log', 'array']],
            ] as $setting => [$value, $bad]) {
                if (in_array($value, $bad, true)) {
                    $add(self::ERROR, $setting, sprintf('Still on the "%s" driver in production: nothing reaches real people.', $value));
                }
            }

            if (config('platform.otp.driver') === 'whatsapp' && config('whatsapp.driver') !== 'cloud') {
                $add(self::ERROR, 'OTP_DRIVER', 'Sign-in codes go by WhatsApp but WhatsApp Cloud is not configured: nobody can sign in.');
            }
            if (in_array(config('queue.default'), ['sync', 'null'], true)) {
                $add(self::ERROR, 'QUEUE_CONNECTION', 'The queue runs inline (or drops jobs) in production: use redis with Horizon.');
            }
            if (in_array(config('cache.default'), ['array', 'null'], true)) {
                $add(self::ERROR, 'CACHE_STORE', 'The cache does not persist between requests: rate limits, locks and the scheduler heartbeat break.');
            }
            if (config('session.driver') === 'array') {
                $add(self::ERROR, 'SESSION_DRIVER', 'Sessions do not persist: nobody can stay signed in to the admin panel.');
            }
            if (config('platform.otp.fixed_code') !== null && config('platform.otp.fixed_code') !== '') {
                $add(self::WARNING, 'OTP_FIXED_CODE', 'A fixed OTP code is set. It is ignored in production; remove it.');
            }
            if (! str_starts_with((string) config('app.url'), 'https://')) {
                $add(self::WARNING, 'APP_URL', 'The app URL is not https: links in messages and e-mails would be insecure.');
            }
            if (trim((string) config('sentry.dsn')) === '') {
                $add(self::WARNING, 'SENTRY_LARAVEL_DSN', 'No Sentry DSN: production errors are only in the log files.');
            }
            if (config('platform.dispatch.locator') === 'database') {
                $add(self::WARNING, 'DISPATCH_LOCATOR', 'Driver search uses the database: use redis for live dispatch at scale.');
            }
        }

        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            $add(self::ERROR, 'DB_CONNECTION', 'The database cannot be reached with the configured connection.');
        }

        try {
            if ($this->heartbeat->isStale()) {
                $add(self::WARNING, 'scheduler', 'No recent scheduler heartbeat: make sure cron runs php artisan schedule:run every minute.');
            }
        } catch (Throwable) {
            $add(self::ERROR, 'CACHE_STORE', 'The cache store cannot be reached: rate limits, locks and the scheduler heartbeat do not work.');
        }

        return $findings;
    }
}
