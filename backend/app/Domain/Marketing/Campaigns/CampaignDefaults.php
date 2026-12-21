<?php

namespace App\Domain\Marketing\Campaigns;

use App\Domain\Branches\Models\Company;
use App\Domain\Marketing\Models\Campaign;

/**
 * The starter set: one enabled company-level campaign per trigger (broadcasts
 * excepted). Idempotent: an existing campaign is never touched, so HQ's own
 * edits survive re-runs. Copy is left empty so the localized defaults apply
 * until someone writes their own.
 */
final class CampaignDefaults
{
    /** The birthday treat: 20% off, a week to enjoy it. */
    public static function birthdayTreat(): CouponSpec
    {
        return new CouponSpec('percent', 20, validDays: 7);
    }

    /**
     * The reward each trigger starts with. Win-back steps and birthday points
     * come from the trigger's params, not from a coupon here.
     */
    public static function reward(CampaignTrigger $trigger): ?CouponSpec
    {
        return match ($trigger) {
            // A first order at the other brand: 15% off, two weeks to use it.
            CampaignTrigger::CrossBrand => new CouponSpec('percent', 15, validDays: 14),
            // Time-boxed by the trigger (offer_minutes); the coupon lives a day at most.
            CampaignTrigger::IdleCapacity => new CouponSpec('percent', 20, validDays: 1),
            CampaignTrigger::Moment => new CouponSpec('percent', 10, validDays: 1),
            CampaignTrigger::Birthday => self::birthdayTreat(),
            default => null,
        };
    }

    /** @return int campaigns created */
    public function install(Company $company): int
    {
        $created = 0;

        foreach (CampaignTrigger::cases() as $trigger) {
            if ($trigger === CampaignTrigger::Broadcast) {
                continue;
            }

            $campaign = Campaign::query()->firstOrCreate(
                ['company_id' => $company->id, 'brand_id' => null, 'trigger' => $trigger->value],
                [
                    'name' => __('marketing.triggers.'.$trigger->value, [], 'en'),
                    'enabled' => true,
                    'cooldown_hours' => null,
                    'params' => null,
                    'reward' => self::reward($trigger)?->toArray(),
                    'copy' => null,
                ],
            );

            if ($campaign->wasRecentlyCreated) {
                $created++;
            }
        }

        return $created;
    }

    /** @return int campaigns created across every company */
    public function installAll(): int
    {
        $created = 0;
        Company::query()->orderBy('id')->each(function (Company $company) use (&$created): void {
            $created += $this->install($company);
        });

        return $created;
    }
}
