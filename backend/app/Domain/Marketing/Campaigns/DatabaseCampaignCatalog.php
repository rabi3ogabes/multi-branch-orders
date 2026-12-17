<?php

namespace App\Domain\Marketing\Campaigns;

use App\Domain\Marketing\Models\Campaign;
use Illuminate\Contracts\Translation\Translator;

/**
 * Campaigns from the `campaigns` table. A brand's own row wins over the
 * company default; stored params are laid over the trigger's defaults
 * (CampaignTrigger::params()), a missing cooldown takes the trigger's, and
 * missing copy falls back to lang/{locale}/campaigns.php, then to a generic
 * line from lang/{locale}/marketing.php.
 */
final class DatabaseCampaignCatalog implements CampaignCatalog
{
    public const LOCALES = ['en', 'ar'];

    public function __construct(private readonly Translator $translator) {}

    public function find(CampaignTrigger $trigger, int $companyId, ?int $brandId = null): ?CampaignConfig
    {
        if ($trigger === CampaignTrigger::Broadcast) {
            return null;
        }

        $rows = Campaign::query()
            ->where('company_id', $companyId)
            ->where('trigger', $trigger->value)
            ->where(fn ($q) => $brandId === null
                ? $q->whereNull('brand_id')
                : $q->whereNull('brand_id')->orWhere('brand_id', $brandId))
            ->get();

        $row = $rows->firstWhere('brand_id', $brandId) ?? $rows->firstWhere('brand_id', null);

        return $row instanceof Campaign ? $this->toConfig($row) : null;
    }

    public function toConfig(Campaign $campaign): CampaignConfig
    {
        $trigger = $campaign->trigger;

        return new CampaignConfig(
            id: $campaign->id,
            trigger: $trigger,
            companyId: $campaign->company_id,
            brandId: $campaign->brand_id,
            enabled: $campaign->enabled,
            cooldownHours: $campaign->cooldown_hours ?? $trigger->defaultCooldownHours(),
            params: array_replace($trigger->params(), $campaign->params ?? []),
            reward: self::reward($campaign->reward),
            copy: $this->copy($trigger, $campaign->copy ?? []),
        );
    }

    /**
     * Stored copy per locale, each blank field filled from the defaults.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, array{title: string, body: string}>
     */
    public function copy(CampaignTrigger $trigger, array $stored): array
    {
        $copy = [];
        foreach (self::LOCALES as $locale) {
            $own = is_array($stored[$locale] ?? null) ? $stored[$locale] : [];
            $copy[$locale] = [
                'title' => self::filled($own['title'] ?? null) ?? $this->defaultText($trigger, 'title', $locale),
                'body' => self::filled($own['body'] ?? null) ?? $this->defaultText($trigger, 'body', $locale),
            ];
        }

        return $copy;
    }

    /** The trigger's default title or body in a locale. */
    public function defaultText(CampaignTrigger $trigger, string $field, string $locale): string
    {
        foreach (['campaigns.'.$trigger->value.'.'.$field, 'marketing.fallback_copy.'.$field] as $key) {
            if ($this->translator->has($key, $locale, false)) {
                $text = $this->translator->get($key, [], $locale);
                if (is_string($text) && $text !== '') {
                    return $text;
                }
            }
        }

        return $field === 'title' ? 'Something new for you' : 'Open the app to see what we picked for you.';
    }

    /** @param array<string, mixed>|null $reward */
    public static function reward(?array $reward): ?CouponSpec
    {
        return is_array($reward) && is_string($reward['type'] ?? null) && $reward['type'] !== ''
            ? CouponSpec::fromArray($reward)
            : null;
    }

    private static function filled(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? $value : null;
    }
}
