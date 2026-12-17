<?php

namespace Tests\Feature\Marketing\Triggers\Fakes;

use App\Domain\Marketing\Campaigns\CampaignCatalog;
use App\Domain\Marketing\Campaigns\CampaignConfig;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Campaigns\MarketingMessage;
use App\Domain\Marketing\Campaigns\MarketingSender;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Marketing\Triggers\Weather\WeatherNow;
use App\Domain\Marketing\Triggers\Weather\WeatherProvider;
use Illuminate\Contracts\Foundation\Application;

/**
 * A campaign catalog that holds what the test put in it, a sender that
 * records every message (and answers Sent, or what the test asks), and a
 * weather that says what the test wants.
 */
final class TriggerFakes implements CampaignCatalog, MarketingSender, WeatherProvider
{
    /** @var array<string, CampaignConfig> */
    public array $campaigns = [];

    /** @var list<MarketingMessage> */
    public array $sent = [];

    public SendOutcome $answer = SendOutcome::Sent;

    public ?WeatherNow $weather = null;

    public static function install(Application $app): self
    {
        $fakes = new self;
        $app->instance(CampaignCatalog::class, $fakes);
        $app->instance(MarketingSender::class, $fakes);
        $app->instance(WeatherProvider::class, $fakes);

        return $fakes;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function campaign(CampaignTrigger $trigger, int $companyId, ?int $brandId = null, array $params = [], ?CouponSpec $reward = null, bool $enabled = true): CampaignConfig
    {
        $config = new CampaignConfig(
            id: count($this->campaigns) + 1,
            trigger: $trigger,
            companyId: $companyId,
            brandId: $brandId,
            enabled: $enabled,
            cooldownHours: 24,
            params: $params,
            reward: $reward,
            copy: [
                'en' => ['title' => __('campaigns.'.$trigger->value.'.title', [], 'en'), 'body' => __('campaigns.'.$trigger->value.'.body', [], 'en')],
                'ar' => ['title' => __('campaigns.'.$trigger->value.'.title', [], 'ar'), 'body' => __('campaigns.'.$trigger->value.'.body', [], 'ar')],
            ],
        );
        $this->campaigns[$trigger->value.':'.$companyId] = $config;
        if ($brandId !== null) {
            $this->campaigns[$trigger->value.':'.$companyId.':'.$brandId] = $config;
        }

        return $config;
    }

    public function find(CampaignTrigger $trigger, int $companyId, ?int $brandId = null): ?CampaignConfig
    {
        return $this->campaigns[$trigger->value.':'.$companyId.':'.$brandId] ?? $this->campaigns[$trigger->value.':'.$companyId] ?? null;
    }

    public function send(MarketingMessage $message): SendOutcome
    {
        $this->sent[] = $message;

        return $this->answer;
    }

    public function current(float $lat, float $lng): ?WeatherNow
    {
        return $this->weather;
    }

    /** @return list<MarketingMessage> */
    public function of(CampaignTrigger $trigger): array
    {
        return array_values(array_filter($this->sent, fn (MarketingMessage $m) => $m->campaign->trigger === $trigger));
    }
}
