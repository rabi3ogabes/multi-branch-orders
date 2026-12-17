<?php

namespace App\Domain\Marketing\Campaigns;

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Company;
use App\Domain\Marketing\Models\CampaignMessage;
use App\Domain\Notifications\Preferences\ChannelPreferences;
use App\Domain\Notifications\Preferences\CustomerPreferences;
use App\Domain\Notifications\Router\NotificationKind;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Gathers the facts for one message and asks SendPolicy. Shared by the
 * sender and by broadcasts, which check before issuing a coupon so no
 * voucher is minted for a message that will not go out.
 *
 * - Dedupe and cooldown look at this trigger's messages in this company
 *   (so a brand override and the company default share them); cross-brand
 *   discovery cools down per brand. Broadcasts look at their own broadcast.
 * - The weekly cap counts sent messages of every trigger that counts toward
 *   it, over the last 7 days.
 * - A campaign whose params say `channel: push` never uses WhatsApp.
 */
final class SendGate
{
    public function __construct(
        private readonly SendPolicy $policy,
        private readonly SettingsService $settings,
        private readonly CustomerPreferences $preferences,
    ) {}

    public function check(MarketingMessage $message, ?CarbonImmutable $now = null): PolicyVerdict
    {
        return $this->policy->evaluate($this->facts($message, $now ?? CarbonImmutable::now()));
    }

    public function facts(MarketingMessage $message, CarbonImmutable $now): SendFacts
    {
        $campaign = $message->campaign;
        $trigger = $campaign->trigger;
        $scope = $this->scope($message);
        $prefs = $this->preferences($message);
        $cap = $this->settings->get('marketing.max_push_per_week', $scope);

        return new SendFacts(
            now: $now,
            enabled: $campaign->enabled,
            duplicate: $this->history($message)->where('dedupe_key', $message->dedupeKey)->exists(),
            lastSentAt: $campaign->cooldownHours > 0 ? $this->lastSentAt($message) : null,
            cooldownHours: $campaign->cooldownHours,
            timezone: $this->timezone($message),
            quietStart: self::time($this->settings->get('marketing.quiet_hours_start', $scope)),
            quietEnd: self::time($this->settings->get('marketing.quiet_hours_end', $scope)),
            countsTowardCap: $trigger->countsTowardCap(),
            sentThisWeek: $trigger->countsTowardCap() ? $this->sentThisWeek($message, $now) : 0,
            weeklyCap: is_numeric($cap) ? max(0, (int) $cap) : null,
            pushAllowed: $prefs->push,
            whatsappAllowed: $prefs->whatsapp,
        );
    }

    /** The marketing channels this customer allows, narrowed by the campaign's channel hint. */
    public function preferences(MarketingMessage $message): ChannelPreferences
    {
        $prefs = $this->preferences->for($message->customer, NotificationKind::Marketing);
        $pushOnly = ($message->campaign->params['channel'] ?? 'auto') === 'push';

        return new ChannelPreferences($prefs->push, $prefs->whatsapp && ! $pushOnly, false);
    }

    public function scope(MarketingMessage $message): SettingScope
    {
        return new SettingScope($message->campaign->companyId, $message->brandId ?? $message->campaign->brandId, $message->branchId);
    }

    /**
     * Earlier messages of the same campaign to this customer.
     *
     * @return Builder<CampaignMessage>
     */
    public function history(MarketingMessage $message): Builder
    {
        $campaign = $message->campaign;
        $query = CampaignMessage::query()->where('customer_id', $message->customer->id);

        if ($campaign->trigger === CampaignTrigger::Broadcast) {
            return $query->where('broadcast_id', $campaign->id);
        }

        return $query->where('company_id', $campaign->companyId)->where('trigger', $campaign->trigger->value);
    }

    private function lastSentAt(MarketingMessage $message): ?CarbonImmutable
    {
        $query = $this->history($message)->where('outcome', SendOutcome::Sent->value);

        if ($message->campaign->trigger === CampaignTrigger::CrossBrand) {
            $query->where('brand_id', $message->brandId);
        }

        $last = $query->max('sent_at');

        return $last === null ? null : CarbonImmutable::parse((string) $last);
    }

    private function sentThisWeek(MarketingMessage $message, CarbonImmutable $now): int
    {
        $capped = array_values(array_map(
            fn (CampaignTrigger $t) => $t->value,
            array_filter(CampaignTrigger::cases(), fn (CampaignTrigger $t) => $t->countsTowardCap()),
        ));

        return CampaignMessage::query()
            ->where('customer_id', $message->customer->id)
            ->where('outcome', SendOutcome::Sent->value)
            ->whereIn('trigger', $capped)
            ->where('sent_at', '>', $now->subDays(7))
            ->count();
    }

    /** The branch's timezone, else the company's, else the app's. */
    private function timezone(MarketingMessage $message): string
    {
        if ($message->branchId !== null) {
            $timezone = Branch::withoutGlobalScopes()->whereKey($message->branchId)->value('timezone');
            if (is_string($timezone) && $timezone !== '') {
                return $timezone;
            }
        }

        $timezone = Company::query()->whereKey($message->campaign->companyId)->value('timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : (string) config('app.timezone', 'UTC');
    }

    private static function time(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
