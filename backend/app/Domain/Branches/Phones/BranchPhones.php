<?php

namespace App\Domain\Branches\Phones;

use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Models\Device;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The phones that ring for each branch: the same staff and devices
 * BranchOrderPush sends new orders to, plus the sign-ins that never signed up
 * for alerts. Read from the sign-ins themselves, because a phone re-registers
 * only when its app starts, while its sign-in is used every minute.
 */
final class BranchPhones
{
    /** Heard from within this long: the app is running. */
    private const OPEN_MINUTES = 3;

    /** Not heard from for this long: nobody should count on it. */
    private const QUIET_HOURS = 24;

    /**
     * @param  list<int>  $branchIds
     * @return array<int, list<BranchPhone>> every branch asked for, its best phone first
     */
    public function forBranches(array $branchIds, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $phones = array_fill_keys($branchIds, []);

        $staff = DB::table('branch_user')
            ->join('users', 'users.id', '=', 'branch_user.user_id')
            ->whereIn('branch_user.branch_id', $branchIds)
            ->get(['branch_user.branch_id', 'branch_user.user_id', 'users.name']);
        if ($staff->isEmpty()) {
            return $phones;
        }

        $byUser = $this->byUser($staff->pluck('user_id')->unique()->values(), $now);
        foreach ($staff as $member) {
            foreach ($byUser[(int) $member->user_id] ?? [] as $phone) {
                $phones[(int) $member->branch_id][] = $this->phone((string) $member->name, $phone, $now);
            }
        }

        return array_map(function (array $list): array {
            usort($list, fn (BranchPhone $a, BranchPhone $b): int => [$a->state->rank(), $b->seenAt?->getTimestamp() ?? 0] <=> [$b->state->rank(), $a->seenAt?->getTimestamp() ?? 0]);

            return $list;
        }, $phones);
    }

    public static function minVersion(): string
    {
        return (string) config('platform.restaurant_app.min_version');
    }

    /** Where a branch downloads the app, in the version alerts are reliable on. */
    public static function downloadUrl(): string
    {
        return str_replace('{version}', self::minVersion(), (string) config('platform.restaurant_app.download_url'));
    }

    /**
     * @param  Collection<int, mixed>  $userIds
     * @return array<int, list<array{version: ?string, seen: ?CarbonImmutable, alerts: bool}>>
     */
    private function byUser(Collection $userIds, CarbonImmutable $now): array
    {
        $devices = Device::query()
            ->whereIn('user_id', $userIds)
            ->where('app', ClientApp::Restaurant->value)
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->get(['id', 'user_id', 'token_id', 'app_version', 'last_seen_at'])
            // Firebase gives a phone a new address now and then; the old one
            // lingers under the same sign-in until a push finds it gone.
            ->unique(fn (Device $d): string => $d->token_id === null ? 'device-'.$d->id : 'sign-in-'.$d->token_id);

        $signIns = DB::table('personal_access_tokens')
            ->where('tokenable_type', (new User)->getMorphClass())
            ->whereIn('tokenable_id', $userIds)
            ->where('abilities', 'like', '%"'.ClientApp::Restaurant->ability().'"%')
            ->where(fn (Builder $q) => $q
                ->whereIn('id', $devices->pluck('token_id')->filter()->values())
                ->orWhere('last_used_at', '>=', $now->subHours(self::QUIET_HOURS)))
            ->get(['id', 'tokenable_id', 'last_used_at'])
            ->keyBy('id');

        $phones = [];
        foreach ($devices as $device) {
            $used = $this->time($signIns->get($device->token_id)?->last_used_at);
            $phones[$device->user_id][] = [
                'version' => $device->app_version,
                'seen' => collect([$device->last_seen_at, $used])->filter()->sortByDesc(fn (CarbonImmutable $t): int => $t->getTimestamp())->first(),
                'alerts' => true,
            ];
            $signIns->forget((int) $device->token_id);
        }
        foreach ($signIns as $signIn) {
            $phones[(int) $signIn->tokenable_id][] = ['version' => null, 'seen' => $this->time($signIn->last_used_at), 'alerts' => false];
        }

        return $phones;
    }

    /** @param array{version: ?string, seen: ?CarbonImmutable, alerts: bool} $phone */
    private function phone(string $userName, array $phone, CarbonImmutable $now): BranchPhone
    {
        $seen = $phone['seen'];
        $outdated = $phone['version'] !== null && version_compare($phone['version'], self::minVersion(), '<');

        return new BranchPhone(
            userName: $userName,
            version: $phone['version'],
            seenAt: $seen,
            state: match (true) {
                $seen === null || $seen->lt($now->subHours(self::QUIET_HOURS)) => PhoneState::Quiet,
                ! $phone['alerts'] => PhoneState::AppOnly,
                $outdated || $phone['version'] === null => PhoneState::Outdated,
                default => PhoneState::Ready,
            },
            open: $seen !== null && $seen->gte($now->subMinutes(self::OPEN_MINUTES)),
            outdated: $outdated,
        );
    }

    private function time(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value, config('app.timezone')) : null;
    }
}
