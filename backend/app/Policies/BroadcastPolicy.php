<?php

namespace App\Policies;

use App\Domain\Marketing\Broadcasts\BroadcastStatus;
use App\Domain\Marketing\Campaigns\MarketingAccess;
use App\Domain\Marketing\Models\Broadcast;
use App\Models\User;

/**
 * Broadcasts: HQ for the whole company, brand managers for their brands.
 * Only drafts and scheduled broadcasts can be edited; only drafts deleted.
 */
class BroadcastPolicy
{
    public function viewAny(User $user): bool
    {
        return MarketingAccess::canUse($user);
    }

    public function view(User $user, Broadcast $broadcast): bool
    {
        return MarketingAccess::canSee($user, $broadcast->company_id, $broadcast->brand_id, companyRowsVisible: false);
    }

    public function create(User $user): bool
    {
        return MarketingAccess::canUse($user);
    }

    public function update(User $user, Broadcast $broadcast): bool
    {
        return $broadcast->status->isEditable() && MarketingAccess::canManage($user, $broadcast->company_id, $broadcast->brand_id);
    }

    public function send(User $user, Broadcast $broadcast): bool
    {
        return $this->update($user, $broadcast);
    }

    public function cancel(User $user, Broadcast $broadcast): bool
    {
        return $broadcast->status->isCancellable() && MarketingAccess::canManage($user, $broadcast->company_id, $broadcast->brand_id);
    }

    public function delete(User $user, Broadcast $broadcast): bool
    {
        return $broadcast->status === BroadcastStatus::Draft && MarketingAccess::canManage($user, $broadcast->company_id, $broadcast->brand_id);
    }
}
