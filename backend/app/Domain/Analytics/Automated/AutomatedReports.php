<?php

namespace App\Domain\Analytics\Automated;

use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Identity\Enums\Role;
use App\Domain\Shared\Settings\SettingScope;
use App\Domain\Shared\Settings\SettingsService;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The weekly and monthly automated reports (reports:send, every 5 minutes).
 *
 * Weekly, to each active brand manager of each active brand: due from
 * Monday reports.weekly_time (default 08:00) in the brand's timezone (its
 * first active branch's, else the company's) and for the rest of that
 * week, covering the previous Monday–Sunday. Off with
 * reports.weekly_enabled = false (brand level).
 *
 * Monthly, to each active HQ admin of each company: due from the 1st at
 * reports.monthly_time (default 09:00) company time and for the rest of
 * that month, covering the previous calendar month. Off with
 * reports.monthly_enabled = false (company level).
 *
 * Idempotent: a report_runs row (kind, period, scope, recipient) is claimed
 * with a unique key before sending, so reruns and a second server skip it.
 * A send that throws releases its claim and is retried on the next run.
 */
final class AutomatedReports
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly WeeklyBrandReport $weekly,
        private readonly MonthlyHqReport $monthly,
        private readonly ReportDelivery $delivery,
    ) {}

    /** @return array{weekly: int, monthly: int} reports sent */
    public function sweep(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();

        return ['weekly' => $this->sweepWeekly($now), 'monthly' => $this->sweepMonthly($now)];
    }

    public function sweepWeekly(CarbonImmutable $now): int
    {
        $sent = 0;
        Brand::withoutGlobalScopes()->where('is_active', true)->orderBy('id')->each(function (Brand $brand) use ($now, &$sent) {
            $monday = $this->weeklyDue($brand, $now);
            if ($monday === null) {
                return;
            }
            $sent += $this->sendWeekly($brand, $monday);
        });

        return $sent;
    }

    public function sweepMonthly(CarbonImmutable $now): int
    {
        $sent = 0;
        Company::query()->orderBy('id')->each(function (Company $company) use ($now, &$sent) {
            $month = $this->monthlyDue($company, $now);
            if ($month === null) {
                return;
            }
            $sent += $this->sendMonthly($company, $month);
        });

        return $sent;
    }

    /** The Monday (Y-m-d) of the week to report now, or null when not due. */
    public function weeklyDue(Brand $brand, CarbonImmutable $now): ?string
    {
        $scope = new SettingScope($brand->company_id, $brand->id);
        if (! (bool) $this->settings->get('reports.weekly_enabled', $scope, true)) {
            return null;
        }

        $local = $now->setTimezone($this->brandTimezone($brand));
        $thisMonday = $local->startOfWeek(CarbonImmutable::MONDAY)->startOfDay();
        [$hour, $minute] = $this->time((string) $this->settings->get('reports.weekly_time', $scope, '08:00'), '08:00');

        return $local->lessThan($thisMonday->setTime($hour, $minute)) ? null : $thisMonday->subWeek()->toDateString();
    }

    /** The month (Y-m) to report now, or null when not due. */
    public function monthlyDue(Company $company, CarbonImmutable $now): ?string
    {
        $scope = new SettingScope($company->id);
        if (! (bool) $this->settings->get('reports.monthly_enabled', $scope, true)) {
            return null;
        }

        $local = $now->setTimezone($company->timezone ?: 'UTC');
        [$hour, $minute] = $this->time((string) $this->settings->get('reports.monthly_time', $scope, '09:00'), '09:00');

        return $local->lessThan($local->startOfMonth()->setTime($hour, $minute)) ? null : $local->startOfMonth()->subMonthNoOverflow()->format('Y-m');
    }

    /** @return int recipients the report was sent to */
    public function sendWeekly(Brand $brand, string $monday): int
    {
        $digest = $this->memo(fn (string $locale) => $this->weekly->compose($brand, $monday, $locale));
        $attach = (bool) $this->settings->get('reports.attach_xlsx', new SettingScope($brand->company_id, $brand->id), true);

        return $this->sendTo($this->brandManagers($brand), ReportRun::WEEKLY, $monday, 'brand:'.$brand->id,
            ['company' => $brand->company_id, 'brand' => $brand->id], $digest, $attach);
    }

    /** @return int recipients the report was sent to */
    public function sendMonthly(Company $company, string $month): int
    {
        $digest = $this->memo(fn (string $locale) => $this->monthly->compose($company, $month, $locale));
        $attach = (bool) $this->settings->get('reports.attach_xlsx', new SettingScope($company->id), true);

        return $this->sendTo($this->hqAdmins($company), ReportRun::MONTHLY, $month, 'company:'.$company->id,
            ['company' => $company->id, 'brand' => null], $digest, $attach);
    }

    /** @return Collection<int, User> */
    public function brandManagers(Brand $brand): Collection
    {
        return User::role(Role::BrandManager->value)
            ->whereIn('id', DB::table('brand_user')->where('brand_id', $brand->id)->select('user_id'))
            ->where('company_id', $brand->company_id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, User> */
    public function hqAdmins(Company $company): Collection
    {
        return User::role(Role::HqAdmin->value)
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->get();
    }

    public function brandTimezone(Brand $brand): string
    {
        $timezone = DB::table('branches')->where('brand_id', $brand->id)->where('is_active', true)->orderBy('id')->value('timezone')
            ?? DB::table('companies')->where('id', $brand->company_id)->value('timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : 'UTC';
    }

    /**
     * @param  Collection<int, User>  $recipients
     * @param  array{company: int, brand: int|null}  $scope
     * @param  Closure(string): Digest  $digest
     */
    private function sendTo(Collection $recipients, string $kind, string $period, string $scopeKey, array $scope, Closure $digest, bool $attach): int
    {
        $sent = 0;
        foreach ($recipients as $user) {
            $claimed = ReportRun::query()->insertOrIgnore([
                'kind' => $kind, 'period' => $period, 'scope_key' => $scopeKey, 'company_id' => $scope['company'],
                'brand_id' => $scope['brand'], 'user_id' => $user->id, 'emailed' => false,
                'created_at' => CarbonImmutable::now(), 'updated_at' => CarbonImmutable::now(),
            ]);
            if ($claimed === 0) {
                continue;
            }

            $run = ReportRun::query()->where(['kind' => $kind, 'period' => $period, 'scope_key' => $scopeKey, 'user_id' => $user->id])->sole();

            try {
                $outcome = $this->delivery->deliver($user, $kind, $digest, $scope, $attach);
            } catch (Throwable $e) {
                $run->delete();
                report($e);

                continue;
            }

            $run->forceFill([
                'channel' => $outcome['channel'],
                'emailed' => $outcome['emailed'],
                'meta' => $digest('en')->figures,
                'sent_at' => CarbonImmutable::now(),
            ])->save();
            $sent++;
        }

        return $sent;
    }

    /**
     * @param  Closure(string): Digest  $compose
     * @return Closure(string): Digest
     */
    private function memo(Closure $compose): Closure
    {
        $cache = [];

        return function (string $locale) use ($compose, &$cache): Digest {
            return $cache[$locale] ??= $compose($locale);
        };
    }

    /** @return array{0: int, 1: int} */
    private function time(string $time, string $fallback): array
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $m) !== 1) {
            preg_match('/^(\d\d):(\d\d)$/', $fallback, $m);
        }

        return [(int) ($m[1] ?? 0), (int) ($m[2] ?? 0)];
    }
}
