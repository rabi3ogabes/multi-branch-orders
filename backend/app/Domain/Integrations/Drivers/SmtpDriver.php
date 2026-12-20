<?php

namespace App\Domain\Integrations\Drivers;

use App\Domain\Integrations\CheckResult;
use App\Domain\Integrations\Field;
use App\Domain\Integrations\IntegrationChannel;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * E-mail over SMTP: order e-mails, manager alerts and reports.
 */
final class SmtpDriver implements IntegrationDriver
{
    public function key(): string
    {
        return 'smtp';
    }

    public function channel(): IntegrationChannel
    {
        return IntegrationChannel::Email;
    }

    public function fields(): array
    {
        return [
            new Field('host', required: true, help: true),
            new Field('port', Field::NUMBER, required: true, default: 587),
            new Field('encryption', Field::SELECT, required: true, default: 'tls', options: ['tls' => 'tls', 'ssl' => 'ssl', 'none' => 'none'], help: true),
            new Field('username'),
            new Field('password', Field::SECRET),
            new Field('from_address', Field::EMAIL, required: true, help: true),
            new Field('from_name'),
        ];
    }

    public function config(array $settings): array
    {
        return [
            'mail.default' => 'smtp',
            'mail.mailers.smtp' => $this->mailer($settings),
            'mail.from.address' => (string) ($settings['from_address'] ?? ''),
            'mail.from.name' => filled($settings['from_name'] ?? null) ? (string) $settings['from_name'] : config('app.name'),
        ];
    }

    public function check(array $settings, ?string $recipient = null): CheckResult
    {
        if ($recipient === null || ! filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            return CheckResult::failed(__('integrations.check.recipient_email'));
        }

        try {
            Mail::build($this->mailer($settings))->raw(__('integrations.check.email_body'), function (Message $message) use ($settings, $recipient): void {
                $message->to($recipient)
                    ->from((string) $settings['from_address'], filled($settings['from_name'] ?? null) ? (string) $settings['from_name'] : (string) config('app.name'))
                    ->subject(__('integrations.check.email_subject'));
            });
        } catch (Throwable $e) {
            return CheckResult::failed(__('integrations.check.failed', ['reason' => $e->getMessage()]));
        }

        return CheckResult::ok(__('integrations.check.email_sent', ['to' => $recipient]));
    }

    public function checkNeedsRecipient(): bool
    {
        return true;
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function mailer(array $settings): array
    {
        return [
            'transport' => 'smtp',
            // smtps: TLS from the first byte (port 465). smtp: STARTTLS when the server offers it.
            'scheme' => ($settings['encryption'] ?? 'tls') === 'ssl' ? 'smtps' : 'smtp',
            'url' => null,
            'host' => (string) ($settings['host'] ?? ''),
            'port' => (int) ($settings['port'] ?? 587),
            'username' => filled($settings['username'] ?? null) ? (string) $settings['username'] : null,
            'password' => filled($settings['password'] ?? null) ? (string) $settings['password'] : null,
            'timeout' => 10,
            'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST) ?: null,
        ];
    }
}
