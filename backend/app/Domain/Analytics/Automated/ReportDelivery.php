<?php

namespace App\Domain\Analytics\Automated;

use App\Domain\Analytics\Reports\Export\ReportExporter;
use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Notifications\Enums\DeliveryStatus;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Preferences\ChannelPreferences;
use App\Domain\Notifications\Router\Notification;
use App\Domain\Notifications\Router\NotificationContent;
use App\Domain\Notifications\Router\NotificationKind;
use App\Domain\Notifications\Router\NotificationRouter;
use App\Domain\Notifications\Router\Recipient;
use App\Domain\Notifications\Support\Locales;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Delivers an automated report to one person:
 *
 * 1. the headline through the Phase 6 router — push to the restaurant app
 *    first, else WhatsApp (a free text inside the service window; outside it
 *    only with notifications.paid_whatsapp_daily_summary and an approved
 *    template `weekly_report` / `monthly_report`: {{1}} title, {{2}} body).
 *    The router's own e-mail fallback is switched off for this send, so the
 *    log shows email as skipped (opted_out) there;
 * 2. always, when the person has an address, the e-mail with the XLSX
 *    attached (reports.attach_xlsx, default on), logged as its own
 *    notification_logs row (event reports.weekly / reports.monthly).
 */
final class ReportDelivery
{
    public function __construct(
        private readonly NotificationRouter $router,
        private readonly ReportExporter $exporter,
    ) {}

    /**
     * @param  Closure(string): Digest  $digest  the report in a language
     * @param  array{company: int, brand: int|null}  $scope
     * @return array{channel: string|null, emailed: bool}
     */
    public function deliver(User $user, string $kind, Closure $digest, array $scope, bool $attach): array
    {
        $locale = Locales::resolve($user->locale);
        $event = 'reports.'.$kind;

        $notification = new Notification(
            event: $event,
            kind: NotificationKind::DailySummary,
            app: ClientApp::Restaurant,
            inApp: false,
            urgent: true,
            pushData: ['type' => $event, 'kind' => $kind],
            content: function (string $language) use ($digest): NotificationContent {
                $d = $digest($language);

                return new NotificationContent(
                    title: $d->title,
                    body: $d->body,
                    whatsappText: $d->title."\n".implode("\n", $d->lines)."\n".$d->url,
                    templateParams: [$d->title, $d->body],
                    mailLines: $d->lines,
                    actionUrl: $d->url,
                    actionLabel: __('reports.automated.action', [], $language),
                );
            },
            link: $digest($locale)->url,
            collapseKey: $event,
            whatsappTemplate: $kind.'_report',
            companyId: $scope['company'],
            brandId: $scope['brand'],
        );

        $routed = $this->router->route($notification, new Recipient($user, new ChannelPreferences(push: true, whatsapp: true, email: false)));

        $emailed = false;
        if (is_string($user->email) && $user->email !== '') {
            $emailed = $this->email($user, $event, $digest($locale), $locale, $scope, $attach);
        }

        return ['channel' => $routed->reachedBy?->value, 'emailed' => $emailed];
    }

    /** @param array{company: int, brand: int|null} $scope */
    private function email(User $user, string $event, Digest $digest, string $locale, array $scope, bool $attach): bool
    {
        $log = [
            'company_id' => $scope['company'], 'brand_id' => $scope['brand'], 'user_id' => $user->id,
            'event' => $event, 'channel' => NotificationChannel::Email, 'recipient' => (string) $user->email,
            'cost_minor' => 0, 'currency' => (string) config('platform.currency'),
            'meta' => ['attachment' => $attach ? $digest->fileName : null, 'figures' => $digest->figures],
        ];

        try {
            $xlsx = null;
            if ($attach) {
                // Sheet names, headers and labels in the recipient's language.
                $previous = app()->getLocale();
                $path = $this->exporter->temporaryPath('xlsx');
                try {
                    app()->setLocale($locale);
                    $this->exporter->xlsx($digest->sheets, $path);
                    $xlsx = (string) file_get_contents($path);
                } finally {
                    app()->setLocale($previous);
                    @unlink($path);
                }
            }

            Mail::to((string) $user->email)->send(new ReportMail($digest, $locale, $xlsx));
            NotificationLog::query()->create([...$log, 'status' => DeliveryStatus::Sent, 'sent_at' => CarbonImmutable::now()]);

            return true;
        } catch (Throwable $e) {
            report($e);
            NotificationLog::query()->create([...$log, 'status' => DeliveryStatus::Failed, 'reason' => Str::limit($e->getMessage(), 250, '…'), 'failed_at' => CarbonImmutable::now()]);

            return false;
        }
    }
}
