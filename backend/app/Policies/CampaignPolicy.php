<?php

namespace App\Policies;

use App\Domain\Marketing\Campaigns\MarketingAccess;
use App\Domain\Marketing\Models\Campaign;
use App\Models\User;

/**
 * Trigger campaigns: HQ runs the company defaults and every brand's
 * override; a brand manager sees the defaults and runs their brand's own.
 * Branch managers have no marketing screens. Company defaults are switched
 * off, never deleted.
 */
class CampaignPolicy
{
    public function viewAny(User $user): bool
    {
        return MarketingAccess::canUse($user);
    }

    public function view(User $user, Campaign $campaign): bool
    {
        return MarketingAccess::canSee($user, $campaign->company_id, $campaign->brand_id, companyRowsVisible: true);
    }

    public function create(User $user): bool
    {
        return MarketingAccess::canUse($user);
    }

    public function update(User $user, Campaign $campaign): bool
    {
        return MarketingAccess::canManage($user, $campaign->company_id, $campaign->brand_id);
    }

    public function delete(User $user, Campaign $campaign): bool
    {
        return $campaign->brand_id !== null && $this->update($user, $campaign);
    }
}
