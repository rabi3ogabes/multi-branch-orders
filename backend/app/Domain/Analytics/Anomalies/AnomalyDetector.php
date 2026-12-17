<?php

namespace App\Domain\Analytics\Anomalies;

use App\Domain\Analytics\Anomalies\Rules\DriverDelayRule;
use App\Domain\Analytics\Anomalies\Rules\RatingDropRule;
use App\Domain\Analytics\Anomalies\Rules\RejectionSpikeRule;
use App\Domain\Analytics\ControlTower\AlertFeed;
use App\Domain\Notifications\Managers\BranchManagers;
use App\Domain\Notifications\Managers\ManagerAlerts;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Collection;

/**
 * Runs the anomaly rules (every 10 minutes, analytics:detect-anomalies) and,
 * for each finding outside its cooldown, writes a control tower alert and
 * tells the right people through the notification router:
 *
 * - rejection spike → the branch's managers;
 * - rating drop → the brand's managers and HQ;
 * - a driver's repeated delays → HQ (dispatch).
 *
 * An entity fires at most once per kind within
 * analytics.anomaly_cooldown_minutes (the feed is the memory).
 */
final class AnomalyDetector
{
    /** @var list<class-string<AnomalyRule>> */
    public const RULES = [RejectionSpikeRule::class, RatingDropRule::class, DriverDelayRule::class];

    public function __construct(
        private readonly Container $app,
        private readonly SettingsService $settings,
        private readonly AlertFeed $feed,
        private readonly ManagerAlerts $alerts,
        private readonly BranchManagers $managers,
    ) {}

    /** @return int alerts written */
    public function sweep(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $written = 0;

        foreach (self::RULES as $class) {
            /** @var AnomalyRule $rule */
            $rule = $this->app->make($class);
            foreach ($rule->detect($now) as $anomaly) {
                if ($this->raise($anomaly, $now)) {
                    $written++;
                }
            }
        }

        return $written;
    }

    public function raise(Anomaly $anomaly, CarbonImmutable $now): bool
    {
        $branch = $anomaly->branch;
        $scope = $branch?->settingScope() ?? new SettingScope($anomaly->companyId);
        $cooldown = max(1, (int) $this->settings->get('analytics.anomaly_cooldown_minutes', $scope, 240));

        if ($this->feed->exists($anomaly->kind, branchId: $branch?->id, driverId: $anomaly->driverId, since: $now->subMinutes($cooldown))) {
            return false;
        }

        $this->feed->record(
            $anomaly->kind,
            $anomaly->severity,
            companyId: $anomaly->companyId,
            brandId: $branch?->brand_id,
            branchId: $branch?->id,
            driverId: $anomaly->driverId,
            replace: $anomaly->replace,
            meta: $anomaly->meta,
            now: $now,
        );

        $this->alerts->anomaly(
            $this->recipients($anomaly),
            $anomaly->kind->value,
            $anomaly->replace,
            $anomaly->companyId,
            $branch,
            $anomaly->driverId,
        );

        return true;
    }

    /**
     * @return Collection<int, User>
     */
    private function recipients(Anomaly $anomaly): Collection
    {
        $branch = $anomaly->branch;

        return match ($anomaly->audience) {
            Anomaly::TO_BRANCH => $branch === null ? new Collection : $this->managers->for($branch),
            Anomaly::TO_BRAND_AND_HQ => ($branch === null ? new Collection : $this->managers->ofBrand($branch->brand_id))
                ->merge($this->managers->hq($anomaly->companyId))->unique('id')->values(),
            default => $this->managers->hq($anomaly->companyId),
        };
    }
}
