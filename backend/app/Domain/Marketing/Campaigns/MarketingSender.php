<?php

namespace App\Domain\Marketing\Campaigns;

/**
 * The only way a marketing message leaves the platform. Enforces, in order: campaign
 * enabled, dedupe, campaign cooldown, quiet hours (branch or company timezone), weekly
 * frequency cap (when the trigger counts toward it), marketing opt-outs; then records a
 * campaign_messages row with a tracking token and routes it through the notification
 * router (kind Marketing; push data {type: pushType ?? 'marketing', mc: token, link}).
 */
interface MarketingSender
{
    public function send(MarketingMessage $message): SendOutcome;
}
