<?php

namespace App\Domain\Notifications\Push;

use App\Domain\Branches\Models\Company;
use App\Domain\Identity\Models\Device;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Token hygiene, the slow half: app installs not seen for N days (setting
 * notifications.device_prune_days, per company; customers without a
 * company use the platform value) are forgotten, so pushes and topic
 * broadcasts stop going to phones that were wiped or abandoned. The fast
 * half is on every send: tokens FCM reports as gone are deleted at once.
 */
final class DevicePruner
{
    private const MIN_DAYS = 7;

    public function __construct(private readonly SettingsService $settings) {}

    public function days(?int $companyId = null): int
    {
        return max(self::MIN_DAYS, (int) $this->settings->get('notifications.device_prune_days', new SettingScope($companyId), 60));
    }

    /** @return int devices removed */
    public function prune(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $removed = 0;

        foreach (Company::query()->pluck('id') as $companyId) {
            $removed += $this->stale($now->subDays($this->days((int) $companyId)))
                ->whereHas('user', fn (Builder $q) => $q->where('company_id', $companyId))
                ->delete();
        }

        return $removed + $this->stale($now->subDays($this->days()))
            ->whereHas('user', fn (Builder $q) => $q->whereNull('company_id'))
            ->delete();
    }

    /**
     * @return Builder<Device>
     */
    private function stale(CarbonImmutable $cutoff): Builder
    {
        return Device::query()->where(fn (Builder $q) => $q
            ->where('last_seen_at', '<', $cutoff)
            ->orWhere(fn (Builder $q) => $q->whereNull('last_seen_at')->where('created_at', '<', $cutoff)));
    }
}
