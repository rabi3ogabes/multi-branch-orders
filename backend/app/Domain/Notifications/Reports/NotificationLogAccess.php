<?php

namespace App\Domain\Notifications\Reports;

use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which notification log rows a panel user may see, like every other tenant
 * table: an HQ admin sees their company's; a brand manager the rows of their
 * brands' branches; a branch manager their branches'. Rows with no branch
 * (none today, kept for future company-wide messages) are HQ-only.
 */
final class NotificationLogAccess
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * @param  Builder<NotificationLog>  $query
     * @return Builder<NotificationLog>
     */
    public function scope(Builder $query, ?User $user): Builder
    {
        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isHqAdmin()) {
            return $user->company_id === null
                ? $query->whereRaw('1 = 0')
                : $query->where('company_id', $user->company_id);
        }

        $branchIds = $this->tenant->branchIds();

        return $branchIds === null ? $query->whereRaw('1 = 0') : $query->whereIn('branch_id', $branchIds);
    }
}
