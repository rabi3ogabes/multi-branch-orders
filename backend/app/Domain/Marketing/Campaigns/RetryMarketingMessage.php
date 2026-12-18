<?php

namespace App\Domain\Marketing\Campaigns;

use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Broadcasts\BroadcastRunner;
use App\Domain\Marketing\Broadcasts\BroadcastStatus;
use App\Domain\Marketing\Models\Broadcast;
use App\Domain\Shared\Queue\ReliableQueueWork;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * A marketing message held back by quiet hours, tried again when they end.
 * It sends through MarketingSender again, so dedupe, cooldown, quiet hours,
 * the weekly cap and opt-outs are all re-checked then. A trigger campaign is
 * re-read (it may have been switched off meanwhile); a broadcast message is
 * rebuilt by the broadcast (variant, coupon) unless it was cancelled.
 */
final class RetryMarketingMessage implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use ReliableQueueWork;

    /** Quiet hours hand the job back with release(), which counts as a try. */
    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [30, 120, 600];

    /**
     * @param  array{campaign: CampaignConfig, customer_id: int, dedupe_key: string, vars: array<string, string|int>, link: string|null, brand_id: int|null, branch_id: int|null, coupon_id: int|null, variant: string|null, push_type: string|null}  $message
     */
    public function __construct(
        public array $message,
        public CarbonImmutable $notBefore,
    ) {}

    /**
     * @return array{campaign: CampaignConfig, customer_id: int, dedupe_key: string, vars: array<string, string|int>, link: string|null, brand_id: int|null, branch_id: int|null, coupon_id: int|null, variant: string|null, push_type: string|null}
     */
    public static function payload(MarketingMessage $message): array
    {
        return [
            'campaign' => $message->campaign,
            'customer_id' => $message->customer->id,
            'dedupe_key' => $message->dedupeKey,
            'vars' => $message->vars,
            'link' => $message->link,
            'brand_id' => $message->brandId,
            'branch_id' => $message->branchId,
            'coupon_id' => $message->couponId,
            'variant' => $message->variant,
            'push_type' => $message->pushType,
        ];
    }

    public function handle(MarketingSender $sender, CampaignCatalog $catalog, BroadcastRunner $broadcasts): ?SendOutcome
    {
        // A queue that ignores delays (sync) runs this at once: hand it back.
        $wait = (int) CarbonImmutable::now()->diffInSeconds($this->notBefore, false);
        if ($wait > 0) {
            $this->release($wait);

            return null;
        }

        $customer = Customer::query()->find($this->message['customer_id']);
        if ($customer === null) {
            return null;
        }

        $stored = $this->message['campaign'];

        if ($stored->trigger === CampaignTrigger::Broadcast) {
            $broadcast = Broadcast::query()->find($stored->id);

            return $broadcast === null || $broadcast->status === BroadcastStatus::Cancelled
                ? null
                : $broadcasts->deliver($broadcast, $customer);
        }

        $current = $catalog->find($stored->trigger, $stored->companyId, $stored->brandId);
        if ($current === null) {
            return null;
        }

        // Today's switch, cooldown and params decide whether it still goes out, but the
        // words stay the ones the trigger chose (a win-back step or a moment has its own
        // copy, and the voucher in it was issued for that text).
        $campaign = new CampaignConfig(
            id: $current->id,
            trigger: $current->trigger,
            companyId: $current->companyId,
            brandId: $current->brandId,
            enabled: $current->enabled,
            cooldownHours: $current->cooldownHours,
            params: $current->params,
            reward: $current->reward,
            copy: $stored->copy,
        );

        return $sender->send(new MarketingMessage(
            campaign: $campaign,
            customer: $customer,
            dedupeKey: $this->message['dedupe_key'],
            vars: $this->message['vars'],
            link: $this->message['link'],
            brandId: $this->message['brand_id'],
            branchId: $this->message['branch_id'],
            couponId: $this->message['coupon_id'],
            variant: $this->message['variant'],
            pushType: $this->message['push_type'],
        ));
    }
}
