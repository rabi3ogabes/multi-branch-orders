<?php

namespace App\Domain\Marketing\Campaigns;

use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Marketing\Models\CampaignMessage;
use App\Domain\Notifications\Router\Notification;
use App\Domain\Notifications\Router\NotificationContent;
use App\Domain\Notifications\Router\NotificationKind;

/**
 * Turns a recorded campaign message into a routable notification.
 *
 * Push payload contract (customer app):
 *   data {type: pushType ?? 'marketing', mc: <token>, link: <path>?mc=<token>}
 *   plus a notification block (title, body). The app opens `link` and posts
 *   `mc` to POST /api/v1/marketing/opens.
 * WhatsApp: inside the free window a service text (title, body, link); a paid
 * `marketing.whatsapp_template` ({{1}} title, {{2}} body, {{3}} link) only
 * when paid WhatsApp marketing is switched on.
 */
final class MarketingNotification
{
    public const PUSH_TYPE = 'marketing';

    /** The message's link with `mc=<token>` appended. */
    public static function trackedLink(?string $link, string $token): string
    {
        $link = $link !== null && $link !== '' ? $link : '/';
        $fragment = '';
        if (($hash = strpos($link, '#')) !== false) {
            $fragment = substr($link, $hash);
            $link = substr($link, 0, $hash);
        }

        return $link.(str_contains($link, '?') ? '&' : '?').'mc='.rawurlencode($token).$fragment;
    }

    public static function absolute(string $link): string
    {
        return preg_match('#^https?://#i', $link) === 1 ? $link : rtrim((string) config('app.url'), '/').'/'.ltrim($link, '/');
    }

    /**
     * @param  array<string, string|int>  $vars
     */
    public function build(MarketingMessage $message, CampaignMessage $record, array $vars): Notification
    {
        $campaign = $message->campaign;
        $link = self::trackedLink($message->link, $record->token);
        $url = self::absolute($link);

        $content = function (string $locale) use ($campaign, $vars, $url): NotificationContent {
            $text = $campaign->text($locale, $vars);

            return new NotificationContent(
                title: $text['title'],
                body: $text['body'],
                whatsappText: $text['title']."\n".$text['body']."\n\n".$url,
                templateParams: [$text['title'], $text['body'], $url],
                mailLines: [$text['body']],
                actionUrl: $url,
                actionLabel: __('marketing.message.open', [], $locale),
            );
        };

        return new Notification(
            event: 'marketing.'.$campaign->trigger->value,
            kind: NotificationKind::Marketing,
            app: ClientApp::Customer,
            inApp: false,
            urgent: false,
            pushData: [
                'type' => $message->pushType ?? self::PUSH_TYPE,
                'mc' => $record->token,
                'link' => $link,
            ],
            content: $content,
            link: $link,
            collapseKey: 'mkt-'.$campaign->trigger->value,
            whatsappTemplate: (string) config('marketing.whatsapp_template', 'marketing_offer'),
            companyId: $campaign->companyId,
            brandId: $message->brandId ?? $campaign->brandId,
            branchId: $message->branchId,
            meta: array_filter([
                'campaign_message_id' => $record->id,
                'trigger' => $campaign->trigger->value,
                'variant' => $message->variant,
            ], fn ($v) => $v !== null),
        );
    }
}
