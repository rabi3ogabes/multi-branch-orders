<?php

namespace App\Domain\Marketing\Campaigns;

/**
 * A campaign as the triggers see it: the brand override if there is one, else the
 * company default. Copy has {placeholders} the trigger fills in (e.g. {name}, {brand},
 * {code}, {points}, {date}).
 */
final readonly class CampaignConfig
{
    /**
     * @param  array<string, mixed>  $params  the trigger's params() merged with stored overrides
     * @param  array<string, array{title: string, body: string}>  $copy  by locale (en, ar)
     */
    public function __construct(
        public int $id,
        public CampaignTrigger $trigger,
        public int $companyId,
        public ?int $brandId,
        public bool $enabled,
        public int $cooldownHours,
        public array $params,
        public ?CouponSpec $reward,
        public array $copy,
    ) {}

    /**
     * Title and body in this locale (falls back to the other one), placeholders filled.
     *
     * @param  array<string, string|int>  $vars
     * @return array{title: string, body: string}
     */
    public function text(string $locale, array $vars = []): array
    {
        $copy = $this->copy[$locale] ?? $this->copy['ar'] ?? $this->copy['en'] ?? ['title' => '', 'body' => ''];
        $replace = [];
        foreach ($vars as $key => $value) {
            $replace['{'.$key.'}'] = (string) $value;
        }

        return ['title' => strtr($copy['title'], $replace), 'body' => strtr($copy['body'], $replace)];
    }
}
