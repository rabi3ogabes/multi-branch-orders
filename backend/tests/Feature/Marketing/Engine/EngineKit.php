<?php

namespace Tests\Feature\Marketing\Engine;

use App\Domain\Customers\Models\Customer;
use App\Domain\Identity\Models\Device;
use App\Domain\Marketing\Campaigns\CampaignCatalog;
use App\Domain\Marketing\Campaigns\CampaignConfig;
use App\Domain\Marketing\Campaigns\CampaignDefaults;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\MarketingMessage;
use App\Domain\Marketing\Campaigns\MarketingSender;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Models\User;
use Illuminate\Contracts\Foundation\Application;
use Tests\Feature\Notifications\Fakes\RecordingPush;
use Tests\Support\OrderKit;

/**
 * The order kit (one brand, two Riyadh branches) with the default campaigns
 * installed, a customer who allows marketing push and has the customer app
 * installed, and pushes recorded instead of sent.
 */
final class EngineKit
{
    public OrderKit $kit;

    public RecordingPush $push;

    public Customer $customer;

    public static function build(Application $app): self
    {
        $engine = new self;
        $engine->kit = OrderKit::build();
        $engine->push = RecordingPush::install($app);
        app(CampaignDefaults::class)->install($engine->kit->company);

        $engine->kit->customer->forceFill(['name' => 'Sara Ahmed', 'locale' => 'en'])->save();
        $engine->customer = Customer::for($engine->kit->customer);
        $engine->device($engine->kit->customer);

        return $engine;
    }

    public function device(User $user, string $locale = 'en'): Device
    {
        return Device::query()->create([
            'user_id' => $user->id, 'fcm_token' => 'tok-'.$user->id.'-'.$locale, 'platform' => 'android', 'app' => 'customer', 'locale' => $locale,
        ]);
    }

    /** A second customer of the kit's company with the app installed. */
    public function anotherCustomer(string $name = 'Omar Saleh'): Customer
    {
        $user = User::factory()->customer()->create(['name' => $name, 'locale' => 'en'])->refresh();
        $this->device($user);

        return Customer::for($user);
    }

    public function campaign(CampaignTrigger $trigger, ?int $brandId = null): CampaignConfig
    {
        $config = app(CampaignCatalog::class)->find($trigger, $this->kit->company->id, $brandId);
        if ($config === null) {
            throw new \RuntimeException('No campaign for '.$trigger->value);
        }

        return $config;
    }

    /**
     * @param  array<string, string|int>  $vars
     */
    public function send(CampaignTrigger $trigger, string $key, ?Customer $customer = null, array $vars = [], ?int $brandId = null, ?string $link = null): SendOutcome
    {
        return app(MarketingSender::class)->send(new MarketingMessage(
            campaign: $this->campaign($trigger),
            customer: $customer ?? $this->customer,
            dedupeKey: $key,
            vars: $vars,
            link: $link,
            brandId: $brandId ?? $this->kit->brand->id,
            branchId: $this->kit->north->id,
        ));
    }
}
