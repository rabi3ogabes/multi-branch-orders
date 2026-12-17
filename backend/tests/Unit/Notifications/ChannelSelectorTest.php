<?php

use App\Domain\Notifications\Enums\MessageCategory;
use App\Domain\Notifications\Enums\NotificationChannel;
use App\Domain\Notifications\Router\ChannelDecision;
use App\Domain\Notifications\Router\ChannelFacts;
use App\Domain\Notifications\Router\ChannelSelector;
use App\Domain\Notifications\Router\RoutePlan;
use App\Domain\Notifications\WhatsApp\ApprovedTemplate;

/**
 * Facts for an urgent notification to someone reachable everywhere: in-app
 * surface, one device, WhatsApp allowed (window closed), an e-mail address.
 *
 * @param  array<string, mixed>  $overrides
 */
function selectorFacts(array $overrides = []): ChannelFacts
{
    return new ChannelFacts(...[
        'inAppSurface' => true,
        'urgent' => true,
        'pushAllowed' => true,
        'pushDevices' => 1,
        'whatsappAvailable' => true,
        'whatsappAllowed' => true,
        'phone' => '+966500000001',
        'canMessage' => true,
        'windowOpen' => false,
        'hasWhatsAppText' => true,
        'paidAllowed' => false,
        'template' => null,
        'emailAllowed' => true,
        'email' => 'sara@example.com',
        'rates' => ['service' => 0, 'utility' => 4, 'authentication' => 4, 'marketing' => 17],
        'currency' => 'SAR',
        ...$overrides,
    ]);
}

function selectorPlan(array $overrides = []): RoutePlan
{
    return (new ChannelSelector)->select(selectorFacts($overrides));
}

/** @return array<string, string> channel => 'use' | skip reason */
function selectorVerdicts(RoutePlan $plan): array
{
    $out = [];
    foreach ($plan->decisions as $d) {
        $out[$d->channel->value] = $d->use ? 'use' : (string) $d->reason;
    }

    return $out;
}

function selectorTemplate(MessageCategory $category = MessageCategory::Utility): ApprovedTemplate
{
    return new ApprovedTemplate('order_status_update', 'en', $category, 3);
}

it('walks the channels cheapest first: in-app, push, WhatsApp, email', function () {
    $plan = selectorPlan(['windowOpen' => true]);

    expect(array_map(fn (ChannelDecision $d) => $d->channel, $plan->decisions))->toBe([
        NotificationChannel::InApp, NotificationChannel::Push, NotificationChannel::WhatsApp, NotificationChannel::Email,
    ])
        ->and(array_map(fn (ChannelDecision $d) => $d->channel, $plan->candidates()))->toBe([
            NotificationChannel::InApp, NotificationChannel::Push, NotificationChannel::WhatsApp, NotificationChannel::Email,
        ]);
});

it('stops at in-app for routine notifications', function () {
    expect(selectorVerdicts(selectorPlan(['urgent' => false])))->toBe([
        'in_app' => 'use',
        'push' => ChannelDecision::SKIP_IN_APP_SUFFICIENT,
        'whatsapp' => ChannelDecision::SKIP_IN_APP_SUFFICIENT,
        'email' => ChannelDecision::SKIP_IN_APP_SUFFICIENT,
    ]);
});

it('needs an out-of-app channel when there is no in-app surface, even for routine messages', function () {
    expect(selectorVerdicts(selectorPlan(['inAppSurface' => false, 'urgent' => false])))->toMatchArray([
        'in_app' => ChannelDecision::SKIP_NO_IN_APP_SURFACE,
        'push' => 'use',
    ]);
});

it('skips push when the person opted out or has no device', function () {
    expect(selectorPlan(['pushAllowed' => false])->for(NotificationChannel::Push)?->reason)->toBe(ChannelDecision::SKIP_OPTED_OUT)
        ->and(selectorPlan(['pushDevices' => 0])->for(NotificationChannel::Push)?->reason)->toBe(ChannelDecision::SKIP_NO_DEVICE);
});

it('skips WhatsApp when not allowed, unavailable, without a phone or after STOP', function (array $overrides, string $reason) {
    expect(selectorPlan($overrides)->for(NotificationChannel::WhatsApp)?->reason)->toBe($reason);
})->with([
    'opted out' => [['whatsappAllowed' => false], ChannelDecision::SKIP_OPTED_OUT],
    'not wired' => [['whatsappAvailable' => false], ChannelDecision::SKIP_UNAVAILABLE],
    'no phone' => [['phone' => null], ChannelDecision::SKIP_NO_PHONE],
    'replied STOP' => [['canMessage' => false, 'windowOpen' => true], ChannelDecision::SKIP_STOPPED],
]);

it('sends a free service text inside the open window', function () {
    $wa = selectorPlan(['windowOpen' => true])->for(NotificationChannel::WhatsApp);

    expect($wa?->use)->toBeTrue()
        ->and($wa?->category)->toBe(MessageCategory::Service)
        ->and($wa?->costMinor)->toBe(0)
        ->and($wa?->isTemplate())->toBeFalse();
});

it('uses a free utility template inside the window when there is no text', function () {
    $wa = selectorPlan(['windowOpen' => true, 'hasWhatsAppText' => false, 'template' => selectorTemplate()])->for(NotificationChannel::WhatsApp);

    expect($wa?->use)->toBeTrue()
        ->and($wa?->category)->toBe(MessageCategory::Utility)
        ->and($wa?->costMinor)->toBe(0)
        ->and($wa?->template?->name)->toBe('order_status_update');
});

it('does not send a marketing template as if it were free inside the window', function () {
    $wa = selectorPlan(['windowOpen' => true, 'hasWhatsAppText' => false, 'template' => selectorTemplate(MessageCategory::Marketing)])->for(NotificationChannel::WhatsApp);

    expect($wa?->use)->toBeFalse()->and($wa?->reason)->toBe(ChannelDecision::SKIP_NO_WINDOW_MESSAGE);
});

it('never pays outside the window unless the setting allows it', function () {
    expect(selectorPlan(['template' => selectorTemplate()])->for(NotificationChannel::WhatsApp)?->reason)->toBe(ChannelDecision::SKIP_WINDOW_CLOSED);
});

it('needs an approved template to pay outside the window', function () {
    expect(selectorPlan(['paidAllowed' => true])->for(NotificationChannel::WhatsApp)?->reason)->toBe(ChannelDecision::SKIP_NO_TEMPLATE);
});

it('prices a paid template from the rate of its category', function () {
    $utility = selectorPlan(['paidAllowed' => true, 'template' => selectorTemplate()])->for(NotificationChannel::WhatsApp);
    $marketing = selectorPlan(['paidAllowed' => true, 'template' => selectorTemplate(MessageCategory::Marketing)])->for(NotificationChannel::WhatsApp);

    expect($utility?->use)->toBeTrue()
        ->and($utility?->category)->toBe(MessageCategory::Utility)
        ->and($utility?->costMinor)->toBe(4)
        ->and($marketing?->costMinor)->toBe(17);
});

it('skips email when opted out or without an address', function () {
    expect(selectorPlan(['emailAllowed' => false])->for(NotificationChannel::Email)?->reason)->toBe(ChannelDecision::SKIP_OPTED_OUT)
        ->and(selectorPlan(['email' => null])->for(NotificationChannel::Email)?->reason)->toBe(ChannelDecision::SKIP_NO_EMAIL)
        ->and(selectorPlan()->for(NotificationChannel::Email)?->use)->toBeTrue();
});

it('is pure: the same facts give the same plan', function () {
    expect(selectorVerdicts(selectorPlan(['windowOpen' => true])))->toBe(selectorVerdicts(selectorPlan(['windowOpen' => true])));
});
