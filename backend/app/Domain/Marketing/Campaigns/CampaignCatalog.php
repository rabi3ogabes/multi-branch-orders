<?php

namespace App\Domain\Marketing\Campaigns;

interface CampaignCatalog
{
    /**
     * The campaign for this trigger: the brand's own if it has one, else the company
     * default. Null if neither exists. Callers still check `enabled`.
     */
    public function find(CampaignTrigger $trigger, int $companyId, ?int $brandId = null): ?CampaignConfig;
}
