<?php

namespace App\Domain\Marketing\Triggers;

use App\Domain\Branches\Models\Brand;
use App\Domain\Customers\Models\Customer;
use App\Domain\Marketing\Campaigns\CampaignCatalog;
use App\Domain\Marketing\Campaigns\CampaignConfig;
use App\Domain\Marketing\Campaigns\CampaignTrigger;
use App\Domain\Marketing\Campaigns\CouponSpec;
use App\Domain\Marketing\Campaigns\MarketingMessage;
use App\Domain\Marketing\Campaigns\MarketingSender;
use App\Domain\Marketing\Campaigns\SendOutcome;
use App\Domain\Marketing\Coupons;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Marketing\Models\TriggerAttempt;
use App\Domain\Notifications\Support\Locales;
use App\Domain\Orders\Enums\CouponType;
use App\Domain\Orders\Routing\RoutingService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * What every trigger shares:
 *
 * - campaign(): the enabled campaign for a trigger (brand override, else the
 *   company default), memoised for one run; null when there is none, it is
 *   switched off, or no catalog is bound;
 * - settled(): this occasion (trigger + customer + dedupe key) was already
 *   handled;
 * - deliver(): issue the reward (a personal single-use coupon), send through
 *   MarketingSender, and record the attempt. A coupon the customer will never
 *   hear about (anything but sent or deferred by quiet hours, which the
 *   sender retries itself with the same coupon) is deleted again.
 *
 * Copy variants: some occasions have their own default copy (lang
 * campaigns.TRIGGER.reward when a voucher goes out, win_back.steps.N,
 * moment.kinds.KIND…). The first variant that exists replaces the campaign's
 * copy per locale, only while that locale still shows the trigger's default
 * text; copy an admin wrote always wins.
 */
final class TriggerDelivery
{
    /** @var array<string, CampaignConfig|null> */
    private array $campaigns = [];

    public function __construct(
        private readonly Container $app,
        private readonly Coupons $coupons,
        private readonly Translator $translator,
    ) {}

    public function campaign(CampaignTrigger $trigger, int $companyId, ?int $brandId = null): ?CampaignConfig
    {
        $key = $trigger->value.':'.$companyId.':'.($brandId ?? '-');
        if (! array_key_exists($key, $this->campaigns)) {
            $config = $this->app->bound(CampaignCatalog::class)
                ? $this->app->make(CampaignCatalog::class)->find($trigger, $companyId, $brandId)
                : null;
            $this->campaigns[$key] = $config !== null && $config->enabled ? $config : null;
        }

        return $this->campaigns[$key];
    }

    /** Forget memoised campaigns (each run starts fresh). */
    public function fresh(): self
    {
        $this->campaigns = [];

        return $this;
    }

    public function settled(CampaignTrigger $trigger, int $customerId, string $dedupeKey): bool
    {
        return TriggerAttempt::query()
            ->where('trigger', $trigger->value)
            ->where('customer_id', $customerId)
            ->where('dedupe_key', $dedupeKey)
            ->exists();
    }

    /**
     * @param  array<string, string|int>  $vars  placeholders; name and the coupon ones (code, offer, percent, amount, date) are added
     * @param  list<string>  $variants  copy variants to try, in order (e.g. ['steps.2'])
     * @param  (callable(Coupon): void)|null  $tweakCoupon  adjust the issued coupon (e.g. a shorter expiry)
     */
    public function deliver(
        CampaignConfig $campaign,
        Customer $customer,
        string $dedupeKey,
        array $vars = [],
        ?string $link = null,
        ?int $brandId = null,
        ?int $branchId = null,
        ?CouponSpec $reward = null,
        ?string $pushType = null,
        array $variants = [],
        ?callable $tweakCoupon = null,
        ?CarbonImmutable $now = null,
    ): ?SendOutcome {
        $trigger = $campaign->trigger;
        if ($this->settled($trigger, $customer->id, $dedupeKey) || ! $this->app->bound(MarketingSender::class)) {
            return null;
        }

        $coupon = null;
        if ($reward !== null) {
            $coupon = $this->coupons->issuePersonal($customer, $reward, $trigger->value, $brandId, $branchId);
            if ($tweakCoupon !== null) {
                $tweakCoupon($coupon);
                $coupon->save();
            }
            $vars = [...$vars, ...self::couponVars($coupon, self::locale($customer))];
        }

        $message = new MarketingMessage(
            campaign: $variants === [] ? $campaign : $this->withVariant($campaign, $variants),
            customer: $customer,
            dedupeKey: $dedupeKey,
            vars: ['name' => self::firstName($customer), ...$vars],
            link: $link,
            brandId: $brandId,
            branchId: $branchId,
            couponId: $coupon?->id,
            pushType: $pushType,
        );

        $outcome = $this->app->make(MarketingSender::class)->send($message);

        $kept = $outcome === SendOutcome::Sent || $outcome === SendOutcome::QuietHours;
        if ($coupon !== null && ! $kept) {
            $coupon->delete();
        }

        try {
            TriggerAttempt::query()->create([
                'trigger' => $trigger,
                'customer_id' => $customer->id,
                'dedupe_key' => $dedupeKey,
                'outcome' => $outcome,
                'branch_id' => $branchId,
                'coupon_id' => $kept ? $coupon?->id : null,
                'attempted_at' => $now ?? CarbonImmutable::now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // A parallel run settled the same occasion; the sender's dedupe kept it to one message.
        }

        return $outcome;
    }

    /** The customer's language for names inside the copy (brand, branch). */
    public static function locale(Customer $customer): string
    {
        return Locales::resolve($customer->user->locale);
    }

    public static function brandName(Brand $brand, Customer $customer): string
    {
        return (string) $brand->localized('name', self::locale($customer));
    }

    public static function firstName(Customer $customer): string
    {
        $name = trim($customer->user->name);

        return $name === '' ? '' : (string) strtok($name, ' ');
    }

    /** @return array<string, string|int> */
    public static function couponVars(Coupon $coupon, ?string $locale = null): array
    {
        $amount = RoutingService::money($coupon->value);

        return [
            'code' => $coupon->code,
            'offer' => __('loyalty.offers.'.$coupon->type->value, ['percent' => $coupon->value, 'amount' => $amount], $locale),
            'percent' => $coupon->type === CouponType::Percent ? $coupon->value : 0,
            'amount' => $coupon->type === CouponType::Fixed ? $amount : '',
            'date' => $coupon->expires_at?->format('d/m') ?? '',
        ];
    }

    /**
     * The campaign with the first existing variant's default copy (e.g.
     * "steps.2", "kinds.rainy") for each locale that still shows the trigger's
     * default text.
     *
     * @param  list<string>  $variants
     */
    public function withVariant(CampaignConfig $campaign, array $variants): CampaignConfig
    {
        $copy = $campaign->copy;
        $base = 'campaigns.'.$campaign->trigger->value;
        foreach ($copy as $locale => $text) {
            $isDefault = $text['title'] === $this->text($base.'.title', $locale)
                && $text['body'] === $this->text($base.'.body', $locale);
            if (! $isDefault) {
                continue;
            }
            foreach ($variants as $variant) {
                $title = $this->text($base.'.'.$variant.'.title', $locale);
                $body = $this->text($base.'.'.$variant.'.body', $locale);
                if ($title !== null && $body !== null) {
                    $copy[$locale] = ['title' => $title, 'body' => $body];
                    break;
                }
            }
        }

        return new CampaignConfig(
            id: $campaign->id,
            trigger: $campaign->trigger,
            companyId: $campaign->companyId,
            brandId: $campaign->brandId,
            enabled: $campaign->enabled,
            cooldownHours: $campaign->cooldownHours,
            params: $campaign->params,
            reward: $campaign->reward,
            copy: $copy,
        );
    }

    private function text(string $key, string $locale): ?string
    {
        if (! $this->translator->has($key, $locale, false)) {
            return null;
        }
        $text = $this->translator->get($key, [], $locale);

        return is_string($text) ? $text : null;
    }
}
