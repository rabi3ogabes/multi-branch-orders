<?php

namespace App\Domain\Notifications\Router;

use App\Domain\Notifications\Enums\DeliveryStatus;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Mail\NotificationMail;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Push\DevicePush;
use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\PushNotification;
use App\Domain\Notifications\Support\Locales;
use App\Domain\Notifications\WhatsApp\ConversationWindow;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use App\Domain\Notifications\WhatsApp\WhatsAppTemplates;
use App\Domain\Shared\Queue\DeliveryGuard;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Delivers one notification to one person on the cheapest effective channel
 * and writes one notification_logs row per channel: sent, skipped (with the
 * reason) or failed. The choice itself is ChannelSelector's (pure, see its
 * docblock for the rules); this class gathers the facts and does the sends.
 *
 * WhatsApp is optional at runtime: until the WhatsApp services are bound
 * (WhatsAppServiceProvider), the channel is skipped as unavailable.
 */
final class NotificationRouter
{
    public function __construct(
        private readonly ChannelSelector $selector,
        private readonly DevicePush $push,
        private readonly SettingsService $settings,
        private readonly Container $container,
        private readonly DeliveryGuard $guard,
    ) {}

    /**
     * Inside a retried queue job (DeliveryGuard), a notification that already
     * went to this person in an earlier try is not sent or logged again.
     */
    public function route(Notification $notification, Recipient $recipient): RouteResult
    {
        $key = $this->guard->key('route:'.$notification->event.':'.($notification->orderId ?? '-').':'.$recipient->user->id);
        $done = $this->guard->recall($key);
        if ($done !== null) {
            return new RouteResult(NotificationChannel::tryFrom($done), []);
        }

        $result = $this->deliver($notification, $recipient);
        $this->guard->remember($key, $result->reachedBy->value ?? 'none');

        return $result;
    }

    private function deliver(Notification $notification, Recipient $recipient): RouteResult
    {
        $facts = $this->facts($notification, $recipient);
        $plan = $this->selector->select($facts);
        $user = $recipient->user;
        $locale = Locales::resolve($user->locale);

        $logs = [];
        $reachedBy = null;

        foreach ($plan->decisions as $decision) {
            if (! $decision->use) {
                $logs[] = $this->log($notification, $recipient, $decision, DeliveryStatus::Skipped, $decision->reason);

                continue;
            }

            if ($decision->channel === NotificationChannel::InApp) {
                $logs[] = $this->log($notification, $recipient, $decision, DeliveryStatus::Sent);

                continue;
            }

            if ($reachedBy !== null) {
                $logs[] = $this->log($notification, $recipient, $decision, DeliveryStatus::Skipped, ChannelDecision::SKIP_ALREADY_REACHED);

                continue;
            }

            $log = $this->attempt($notification, $recipient, $decision, $locale);
            $logs[] = $log;
            if ($log->status === DeliveryStatus::Sent) {
                $reachedBy = $decision->channel;
            }
        }

        return new RouteResult($reachedBy, $logs);
    }

    /** The facts the selector decides on. Lookups are skipped when they cannot matter. */
    public function facts(Notification $notification, Recipient $recipient): ChannelFacts
    {
        $user = $recipient->user;
        $prefs = $recipient->preferences;
        $phone = is_string($user->phone) && $user->phone !== '' ? $user->phone : null;
        $window = $this->bound(ConversationWindow::class);
        $templates = $this->bound(WhatsAppTemplates::class);
        $whatsappAvailable = $window !== null && $this->container->bound(WhatsAppGateway::class);
        $needsOutOfApp = ! $notification->inApp || $notification->urgent;

        $canMessage = false;
        $windowOpen = false;
        $template = null;
        $paidAllowed = false;

        if ($needsOutOfApp && $prefs->whatsapp && $whatsappAvailable && $phone !== null) {
            $canMessage = $window->canMessage($phone);
            $windowOpen = $canMessage && $window->isOpen($phone);
            $scope = new SettingScope($notification->companyId, $notification->brandId, $notification->branchId);
            $paidAllowed = ! $windowOpen && (bool) $this->settings->get($notification->kind->paidWhatsAppSetting(), $scope, false);

            if ($canMessage && $notification->whatsappTemplate !== null && $templates !== null && ($paidAllowed || $windowOpen)) {
                $template = $templates->find($notification->whatsappTemplate, Locales::resolve($user->locale));
            }
        }

        /** @var array<string, int> $rates */
        $rates = array_map('intval', (array) config('whatsapp.rates', []));

        return new ChannelFacts(
            inAppSurface: $notification->inApp,
            urgent: $notification->urgent,
            pushAllowed: $prefs->push,
            pushDevices: $needsOutOfApp && $prefs->push ? $this->push->deviceCount($user, $notification->app) : 0,
            whatsappAvailable: $whatsappAvailable,
            whatsappAllowed: $prefs->whatsapp,
            phone: $phone,
            canMessage: $canMessage,
            windowOpen: $windowOpen,
            hasWhatsAppText: $needsOutOfApp && $notification->content(Locales::resolve($user->locale))->whatsappText !== null,
            paidAllowed: $paidAllowed,
            template: $template,
            emailAllowed: $prefs->email,
            email: is_string($user->email) && $user->email !== '' ? $user->email : null,
            rates: $rates,
            currency: (string) config('whatsapp.currency', config('platform.currency')),
        );
    }

    private function attempt(Notification $notification, Recipient $recipient, ChannelDecision $decision, string $locale): NotificationLog
    {
        try {
            return match ($decision->channel) {
                NotificationChannel::Push => $this->sendPush($notification, $recipient, $decision),
                NotificationChannel::WhatsApp => $this->sendWhatsApp($notification, $recipient, $decision, $locale),
                default => $this->sendEmail($notification, $recipient, $decision, $locale),
            };
        } catch (Throwable $e) {
            report($e);

            return $this->log($notification, $recipient, $decision, DeliveryStatus::Failed, Str::limit($e->getMessage(), 250, '…'));
        }
    }

    private function sendPush(Notification $notification, Recipient $recipient, ChannelDecision $decision): NotificationLog
    {
        $outcome = $this->push->send($recipient->user, $notification->app, function (string $locale) use ($notification): PushMessage {
            $content = $notification->content($locale);

            return new PushMessage(
                $notification->pushData,
                true,
                new PushNotification($content->title, $content->body),
                $notification->link,
                $notification->collapseKey,
                $notification->kind === NotificationKind::Marketing ? 'offers' : null,
            );
        });

        $meta = ['tokens' => $outcome->tokens, 'gone' => $outcome->gone, 'locales' => $outcome->locales];

        return $outcome->reached()
            ? $this->log($notification, $recipient, $decision, DeliveryStatus::Sent, null, $meta)
            : $this->log($notification, $recipient, $decision, DeliveryStatus::Failed, 'all_tokens_gone', $meta);
    }

    private function sendWhatsApp(Notification $notification, Recipient $recipient, ChannelDecision $decision, string $locale): NotificationLog
    {
        $gateway = $this->container->make(WhatsAppGateway::class);
        $phone = (string) $recipient->user->phone;
        $content = $notification->content($locale);
        $template = $decision->template;

        $result = $template !== null
            ? $gateway->sendTemplate($phone, $template->name, $template->language, array_slice($content->templateParams, 0, $template->bodyParamCount))
            : $gateway->sendText($phone, (string) $content->whatsappText, true);

        if ($result->ok) {
            return $this->log($notification, $recipient, $decision, DeliveryStatus::Sent, null, [], $phone, $result->messageId);
        }

        return $this->log($notification, $recipient, $decision, DeliveryStatus::Failed, Str::limit((string) $result->error, 250, '…'), ['error_code' => $result->errorCode], $phone);
    }

    private function sendEmail(Notification $notification, Recipient $recipient, ChannelDecision $decision, string $locale): NotificationLog
    {
        $email = (string) $recipient->user->email;
        Mail::to($email)->send(new NotificationMail($notification->content($locale), $locale));

        return $this->log($notification, $recipient, $decision, DeliveryStatus::Sent, null, [], $email);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function log(
        Notification $notification,
        Recipient $recipient,
        ChannelDecision $decision,
        DeliveryStatus $status,
        ?string $reason = null,
        array $meta = [],
        ?string $address = null,
        ?string $providerMessageId = null,
    ): NotificationLog {
        $now = CarbonImmutable::now();
        $charged = $status === DeliveryStatus::Sent;
        $currency = $decision->channel === NotificationChannel::WhatsApp
            ? (string) config('whatsapp.currency', config('platform.currency'))
            : (string) config('platform.currency');

        return NotificationLog::query()->create([
            'company_id' => $notification->companyId,
            'brand_id' => $notification->brandId,
            'branch_id' => $notification->branchId,
            'user_id' => $recipient->user->id,
            'order_id' => $notification->orderId,
            'event' => $notification->event,
            'channel' => $decision->channel,
            'category' => $decision->use ? $decision->category : null,
            'status' => $status,
            'recipient' => $address,
            'template' => $decision->template?->name,
            'provider_message_id' => $providerMessageId,
            'cost_minor' => $charged ? $decision->costMinor : 0,
            'currency' => $currency,
            'reason' => $reason,
            'meta' => ([...$notification->meta, ...$meta]) ?: null,
            'sent_at' => $charged ? $now : null,
            'failed_at' => $status === DeliveryStatus::Failed ? $now : null,
        ]);
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $abstract
     * @return T|null
     */
    private function bound(string $abstract): ?object
    {
        return $this->container->bound($abstract) ? $this->container->make($abstract) : null;
    }
}
