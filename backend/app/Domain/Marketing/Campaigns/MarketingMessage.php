<?php

namespace App\Domain\Marketing\Campaigns;

use App\Domain\Customers\Models\Customer;

/**
 * One marketing message for one customer, built by a trigger or a broadcast.
 */
final readonly class MarketingMessage
{
    /**
     * @param  string  $dedupeKey  the same key is never sent twice for this campaign and customer
     *                             (e.g. "order:123", "winback:30:2026-12-01", "birthday:2026")
     * @param  array<string, string|int>  $vars  placeholders for the campaign copy
     * @param  string|null  $link  in-app path the message opens (e.g. /b/burger-house)
     * @param  int|null  $couponId  personal coupon issued for this message, if any
     * @param  string|null  $variant  A/B variant key for broadcasts
     */
    public function __construct(
        public CampaignConfig $campaign,
        public Customer $customer,
        public string $dedupeKey,
        public array $vars = [],
        public ?string $link = null,
        public ?int $brandId = null,
        public ?int $branchId = null,
        public ?int $couponId = null,
        public ?string $variant = null,
        public ?string $pushType = null,
    ) {}
}
