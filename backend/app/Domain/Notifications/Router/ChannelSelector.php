<?php

namespace App\Domain\Notifications\Router;

use App\Domain\Notifications\Enums\MessageCategory;
use App\Domain\Notifications\Enums\NotificationChannel;

/**
 * Picks the cheapest effective channel. Pure: same facts, same plan.
 *
 * Order, cheapest first: in-app → push → WhatsApp → email.
 *
 * In-app rule. The in-app surface (the Reverb broadcast that drives the
 * tracking page, the restaurant board) always goes out, for free, whenever
 * the notification has one; it is logged as sent. It counts as *effective
 * on its own* only for routine notifications: nobody may be looking at the
 * screen, so an urgent notification (an order accepted with its ETA, on the
 * way, delivered or ready for pickup, cancelled; every manager alert and the
 * daily summary) also needs one out-of-app channel. A routine one stops at
 * in-app and every other channel is skipped as `in_app_sufficient`.
 *
 * Out-of-app candidates, tried in this order until one gets through:
 * - Push: allowed by the person and at least one device of the target app.
 * - WhatsApp: allowed, a phone on file, and not stopped (replied STOP). Then
 *   - window open: a free service text (or a utility template when there is
 *     no text), cost 0;
 *   - window closed: only when a paid send is explicitly allowed for this
 *     kind of notification (a setting, default off) and an approved template
 *     exists; cost estimated from the template category's rate.
 * - Email: allowed and an address on file.
 */
final class ChannelSelector
{
    public function select(ChannelFacts $facts): RoutePlan
    {
        $decisions = [];

        if (! $facts->inAppSurface) {
            $decisions[] = ChannelDecision::skip(NotificationChannel::InApp, ChannelDecision::SKIP_NO_IN_APP_SURFACE);
        } else {
            $decisions[] = ChannelDecision::use(NotificationChannel::InApp);

            if (! $facts->urgent) {
                foreach ([NotificationChannel::Push, NotificationChannel::WhatsApp, NotificationChannel::Email] as $channel) {
                    $decisions[] = ChannelDecision::skip($channel, ChannelDecision::SKIP_IN_APP_SUFFICIENT);
                }

                return new RoutePlan($decisions);
            }
        }

        $decisions[] = $this->push($facts);
        $decisions[] = $this->whatsapp($facts);
        $decisions[] = $this->email($facts);

        return new RoutePlan($decisions);
    }

    private function push(ChannelFacts $facts): ChannelDecision
    {
        return match (true) {
            ! $facts->pushAllowed => ChannelDecision::skip(NotificationChannel::Push, ChannelDecision::SKIP_OPTED_OUT),
            $facts->pushDevices < 1 => ChannelDecision::skip(NotificationChannel::Push, ChannelDecision::SKIP_NO_DEVICE),
            default => ChannelDecision::use(NotificationChannel::Push),
        };
    }

    private function whatsapp(ChannelFacts $facts): ChannelDecision
    {
        $channel = NotificationChannel::WhatsApp;

        if (! $facts->whatsappAllowed) {
            return ChannelDecision::skip($channel, ChannelDecision::SKIP_OPTED_OUT);
        }
        if (! $facts->whatsappAvailable) {
            return ChannelDecision::skip($channel, ChannelDecision::SKIP_UNAVAILABLE);
        }
        if ($facts->phone === null || $facts->phone === '') {
            return ChannelDecision::skip($channel, ChannelDecision::SKIP_NO_PHONE);
        }
        if (! $facts->canMessage) {
            return ChannelDecision::skip($channel, ChannelDecision::SKIP_STOPPED);
        }

        if ($facts->windowOpen) {
            if ($facts->hasWhatsAppText) {
                return ChannelDecision::use($channel, MessageCategory::Service, 0);
            }
            if ($facts->template !== null && $facts->template->category === MessageCategory::Utility) {
                return ChannelDecision::use($channel, MessageCategory::Utility, 0, $facts->template);
            }

            return ChannelDecision::skip($channel, ChannelDecision::SKIP_NO_WINDOW_MESSAGE);
        }

        if (! $facts->paidAllowed) {
            return ChannelDecision::skip($channel, ChannelDecision::SKIP_WINDOW_CLOSED);
        }
        if ($facts->template === null) {
            return ChannelDecision::skip($channel, ChannelDecision::SKIP_NO_TEMPLATE);
        }

        $category = $facts->template->category;

        return ChannelDecision::use($channel, $category, max(0, (int) ($facts->rates[$category->value] ?? 0)), $facts->template);
    }

    private function email(ChannelFacts $facts): ChannelDecision
    {
        return match (true) {
            ! $facts->emailAllowed => ChannelDecision::skip(NotificationChannel::Email, ChannelDecision::SKIP_OPTED_OUT),
            $facts->email === null || $facts->email === '' => ChannelDecision::skip(NotificationChannel::Email, ChannelDecision::SKIP_NO_EMAIL),
            default => ChannelDecision::use(NotificationChannel::Email),
        };
    }
}
