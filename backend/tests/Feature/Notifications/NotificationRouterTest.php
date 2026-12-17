<?php

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Models\Device;
use App\Domain\Notifications\Enums\DeliveryStatus;
use App\Domain\Notifications\Enums\MessageCategory;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Mail\NotificationMail;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Notifications\Preferences\ChannelPreferences;
use App\Domain\Notifications\Router\Notification;
use App\Domain\Notifications\Router\NotificationContent;
use App\Domain\Notifications\Router\NotificationKind;
use App\Domain\Notifications\Router\NotificationRouter;
use App\Domain\Notifications\Router\Recipient;
use App\Domain\Notifications\WhatsApp\ConversationWindow;
use App\Domain\Notifications\WhatsApp\WhatsAppGateway;
use App\Domain\Notifications\WhatsApp\WhatsAppTemplates;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Notifications\Fakes\FakeWhatsApp;
use Tests\Feature\Notifications\Fakes\RecordingPush;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    $this->push = RecordingPush::install($this->app);
    $this->wa = FakeWhatsApp::install($this->app);
    Mail::fake();

    $this->user = $this->kit->customer;
    $this->user->forceFill(['email' => 'sara@example.com', 'locale' => 'en'])->save();
    Customer::for($this->user);

    $this->notification = fn (bool $urgent = true, bool $inApp = true) => new Notification(
        event: 'order.accepted',
        kind: NotificationKind::OrderUpdate,
        app: ClientApp::Customer,
        inApp: $inApp,
        urgent: $urgent,
        pushData: ['type' => 'order.status', 'order_code' => 'K7Q4MZ'],
        content: fn (string $locale) => new NotificationContent(
            title: $locale === 'ar' ? 'تم تأكيد طلبك' : 'Order confirmed',
            body: 'Body '.$locale,
            whatsappText: 'Text '.$locale,
            templateParams: ['K7Q4MZ', 'Accepted', 'https://example.test/t/K7Q4MZ', 'extra'],
            actionUrl: 'https://example.test/t/K7Q4MZ',
            actionLabel: 'Track',
        ),
        link: '/orders/K7Q4MZ',
        collapseKey: 'order-K7Q4MZ',
        whatsappTemplate: 'order_status_update',
        companyId: $this->kit->company->id,
        brandId: $this->kit->brand->id,
        branchId: $this->kit->north->id,
    );

    $this->route = fn (?Notification $n = null, ?ChannelPreferences $prefs = null) => app(NotificationRouter::class)->route(
        $n ?? ($this->notification)(),
        new Recipient($this->user->refresh(), $prefs ?? new ChannelPreferences(true, true, true)),
    );

    $this->device = fn (string $token, string $locale = 'en', ?User $user = null, string $app = 'customer') => Device::query()->create([
        'user_id' => ($user ?? $this->user)->id, 'fcm_token' => $token, 'platform' => 'android', 'app' => $app, 'locale' => $locale,
    ]);
});

/** @return array<string, string> channel => status[:reason] */
function routedRows(): array
{
    return NotificationLog::query()->orderBy('id')->get()->mapWithKeys(fn (NotificationLog $l) => [
        $l->channel->value => $l->status->value.($l->reason !== null ? ':'.$l->reason : ''),
    ])->all();
}

it('pushes when the person has a device and logs every channel decision at no cost', function () {
    ($this->device)('phone-en', 'en');
    ($this->device)('tablet-ar', 'ar');

    $result = ($this->route)();

    expect($result->reachedBy)->toBe(NotificationChannel::Push)
        ->and(routedRows())->toBe([
            'in_app' => 'sent',
            'push' => 'sent',
            'whatsapp' => 'skipped:window_closed_paid_not_allowed',
            'email' => 'skipped:already_reached',
        ])
        ->and($result->costMinor())->toBe(0)
        ->and($this->wa->sent)->toBe([]);

    // One message per device language, each with its own notification block.
    $byToken = collect($this->push->sent)->mapWithKeys(fn ($s) => [$s['tokens'][0] => $s['message']]);
    expect($byToken['phone-en']->notification?->title)->toBe('Order confirmed')
        ->and($byToken['tablet-ar']->notification?->title)->toBe('تم تأكيد طلبك')
        ->and($byToken['phone-en']->link)->toBe('/orders/K7Q4MZ')
        ->and($byToken['phone-en']->collapseKey)->toBe('order-K7Q4MZ');

    $push = NotificationLog::query()->where('channel', 'push')->sole();
    expect($push->company_id)->toBe($this->kit->company->id)
        ->and($push->branch_id)->toBe($this->kit->north->id)
        ->and($push->user_id)->toBe($this->user->id)
        ->and($push->event)->toBe('order.accepted')
        ->and($push->cost_minor)->toBe(0)
        ->and($push->currency)->toBe('SAR')
        ->and($push->sent_at)->not->toBeNull()
        ->and($push->meta['tokens'])->toBe(2);
});

it('sends a free WhatsApp service text inside the window when there is no device', function () {
    $this->wa->openWindow($this->user->phone);

    $result = ($this->route)();

    expect($result->reachedBy)->toBe(NotificationChannel::WhatsApp)
        ->and(routedRows())->toBe([
            'in_app' => 'sent',
            'push' => 'skipped:no_device',
            'whatsapp' => 'sent',
            'email' => 'skipped:already_reached',
        ])
        ->and($this->wa->sent)->toBe([['kind' => 'text', 'to' => $this->user->phone, 'body' => 'Text en']]);

    $wa = NotificationLog::query()->where('channel', 'whatsapp')->sole();
    expect($wa->category)->toBe(MessageCategory::Service)
        ->and($wa->cost_minor)->toBe(0)
        ->and($wa->recipient)->toBe($this->user->phone)
        ->and($wa->provider_message_id)->toBe('wamid.1');
});

it('falls back to e-mail when the window is closed and paid sends are not allowed', function () {
    $this->wa->approve('order_status_update');

    $result = ($this->route)();

    expect($result->reachedBy)->toBe(NotificationChannel::Email)
        ->and(routedRows())->toBe([
            'in_app' => 'sent',
            'push' => 'skipped:no_device',
            'whatsapp' => 'skipped:window_closed_paid_not_allowed',
            'email' => 'sent',
        ])
        ->and($this->wa->sent)->toBe([]);

    Mail::assertSent(NotificationMail::class, fn (NotificationMail $mail) => $mail->hasTo('sara@example.com')
        && $mail->notification->title === 'Order confirmed'
        && $mail->language === 'en');
});

it('pays for an approved template outside the window only when the setting allows it', function () {
    $this->wa->approve('order_status_update', MessageCategory::Utility, 3);
    $this->kit->setting('notifications.paid_whatsapp_order_updates', true);

    $result = ($this->route)();

    expect($result->reachedBy)->toBe(NotificationChannel::WhatsApp)
        ->and($this->wa->sent)->toBe([[
            'kind' => 'template', 'to' => $this->user->phone, 'name' => 'order_status_update', 'language' => 'en',
            // Only as many body values as the template takes.
            'params' => ['K7Q4MZ', 'Accepted', 'https://example.test/t/K7Q4MZ'],
        ]]);

    $wa = NotificationLog::query()->where('channel', 'whatsapp')->sole();
    expect($wa->category)->toBe(MessageCategory::Utility)
        ->and($wa->template)->toBe('order_status_update')
        ->and($wa->cost_minor)->toBe((int) config('whatsapp.rates.utility'))
        ->and($wa->currency)->toBe('SAR')
        ->and($result->costMinor())->toBe((int) config('whatsapp.rates.utility'));
});

it('never messages a number that replied STOP', function () {
    $this->wa->openWindow($this->user->phone);
    $this->wa->stopped[] = $this->user->phone;

    ($this->route)();

    expect(routedRows()['whatsapp'])->toBe('skipped:replied_stop')
        ->and($this->wa->sent)->toBe([]);
});

it('respects the person’s channel preferences', function () {
    ($this->device)('phone-en');
    $this->wa->openWindow($this->user->phone);

    $result = ($this->route)(null, new ChannelPreferences(false, false, true));

    expect($result->reachedBy)->toBe(NotificationChannel::Email)
        ->and(routedRows())->toBe([
            'in_app' => 'sent',
            'push' => 'skipped:opted_out',
            'whatsapp' => 'skipped:opted_out',
            'email' => 'sent',
        ])
        ->and($this->push->sent)->toBe([]);
});

it('stops at in-app for routine notifications', function () {
    ($this->device)('phone-en');

    $result = ($this->route)(($this->notification)(urgent: false));

    expect($result->reachedBy)->toBeNull()
        ->and(routedRows())->toBe([
            'in_app' => 'sent',
            'push' => 'skipped:in_app_sufficient',
            'whatsapp' => 'skipped:in_app_sufficient',
            'email' => 'skipped:in_app_sufficient',
        ])
        ->and($this->push->sent)->toBe([]);
});

it('moves on to the next channel when one fails, and logs the failure', function () {
    $this->push->gone = ['dead-token'];
    ($this->device)('dead-token');
    $this->wa->openWindow($this->user->phone);
    $this->wa->failWith = 'Re-engagement message';

    $result = ($this->route)();

    expect($result->reachedBy)->toBe(NotificationChannel::Email)
        ->and(routedRows())->toBe([
            'in_app' => 'sent',
            'push' => 'failed:all_tokens_gone',
            'whatsapp' => 'failed:Re-engagement message',
            'email' => 'sent',
        ])
        ->and(Device::query()->where('fcm_token', 'dead-token')->exists())->toBeFalse()
        ->and(NotificationLog::query()->where('channel', 'whatsapp')->sole()->meta['error_code'])->toBe(131047)
        ->and(NotificationLog::query()->where('status', 'failed')->whereNull('failed_at')->exists())->toBeFalse()
        ->and($result->costMinor())->toBe(0);
});

it('skips WhatsApp while the WhatsApp services are not wired', function () {
    foreach ([ConversationWindow::class, WhatsAppGateway::class, WhatsAppTemplates::class] as $abstract) {
        $this->app->offsetUnset($abstract);
    }

    ($this->route)();

    expect(routedRows()['whatsapp'])->toBe('skipped:whatsapp_unavailable');
});

it('logs a skip for every channel when nobody can be reached', function () {
    $this->user->forceFill(['email' => null])->save();

    $result = ($this->route)(($this->notification)(inApp: false));

    expect($result->reached())->toBeFalse()
        ->and(routedRows())->toBe([
            'in_app' => 'skipped:no_in_app_surface',
            'push' => 'skipped:no_device',
            'whatsapp' => 'skipped:window_closed_paid_not_allowed',
            'email' => 'skipped:no_email',
        ])
        ->and(NotificationLog::query()->where('status', DeliveryStatus::Sent)->count())->toBe(0);
});

it('renders a clean localized markdown e-mail, right-to-left in Arabic', function () {
    $content = new NotificationContent(
        title: 'تم تأكيد طلبك #K7Q4MZ',
        body: 'من المتوقع أن يصلك قرابة 19:45.',
        mailLines: ['من المتوقع أن يصلك قرابة 19:45.'],
        actionUrl: 'https://example.test/t/K7Q4MZ',
        actionLabel: 'تابع طلبك',
    );

    $ar = (new NotificationMail($content, 'ar'))->render();
    $en = (new NotificationMail(new NotificationContent('Order confirmed', 'Arriving around 19:45.'), 'en'))->render();

    expect($ar)->toContain('dir="rtl"')
        ->toContain('تم تأكيد طلبك #K7Q4MZ')
        ->toContain('https://example.test/t/K7Q4MZ')
        ->toContain('تابع طلبك')
        ->and($en)->toContain('Order confirmed')
        ->toContain('Arriving around 19:45.')
        ->not->toContain('dir="rtl"');
});
