<?php

namespace App\Domain\Demo;

use App\Domain\Identity\Enums\ClientApp;
use App\Domain\Identity\Enums\Role;
use App\Models\User;
use Database\Seeders\DemoBranchManagers;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * The seeded demo accounts, offered as one-tap sign-ins on every login page.
 *
 * Only ever on a demo site: the environment is local or demo AND a fixed
 * one-time code is set. Production never lists an account or accepts the
 * fixed code (OtpService refuses it there too).
 */
final class DemoAccounts
{
    /** Phones of the seeded people, in the order the buttons show them. */
    public const PHONES = [
        '+97455000001', // HQ admin
        '+97455000002', // Brand manager
        '+97455000003', // Branch manager
        '+97455000004', // Branch staff
        '+97455000005', // Driver
        '+97455000006', // Driver
        '+97455000007', // Customer
    ];

    public static function enabled(): bool
    {
        $code = config('platform.otp.fixed_code');

        return app()->environment(['local', 'demo']) && is_string($code) && $code !== '';
    }

    public static function code(): string
    {
        return (string) config('platform.otp.fixed_code');
    }

    public static function isDemoPhone(?string $phone): bool
    {
        return in_array($phone, [...self::PHONES, ...DemoBranchManagers::phones()], true);
    }

    /**
     * The accounts that can sign in to [$app], each with its role. The branch
     * app lists one account per branch, brand by brand, each with the brand
     * and branch it works at, so a tester can sign in as any branch in one
     * tap; its brand manager follows them.
     *
     * @return list<array{name: string, phone: string, role: string, brand: string|null, branch: string|null}>
     */
    public static function forApp(ClientApp $app): array
    {
        $phones = $app === ClientApp::Restaurant ? [...self::PHONES, ...DemoBranchManagers::phones()] : self::PHONES;

        $accounts = self::users($phones, ['roles', 'branches.brand'])
            ->filter(fn (User $user) => $user->hasAnyRole($app->roles()))
            ->values()
            ->map(function (User $user, int $position) use ($app): array {
                $role = (string) $user->getRoleNames()->first();
                $branch = $app === ClientApp::Restaurant && $role !== Role::BrandManager->value
                    ? $user->branches->sortBy('id')->first()
                    : null;

                return [
                    'name' => (string) $user->name,
                    'phone' => (string) $user->phone,
                    'role' => $role,
                    'brand' => $branch?->brand->localized('name'),
                    'branch' => $branch?->localized('name'),
                    // Branches first, brand by brand and the manager before the staff; then the rest as seeded.
                    'sort' => $branch === null
                        ? sprintf('1-%03d', $position)
                        : sprintf('0-%05d-%s-%s-%s', $branch->brand->sort, $branch->brand->localized('name'), $branch->localized('name'), $role === Role::BranchManager->value ? 0 : 1),
                ];
            })
            ->all();

        usort($accounts, fn (array $a, array $b): int => strcmp($a['sort'], $b['sort']));

        return array_map(function (array $account): array {
            unset($account['sort']);

            return $account;
        }, $accounts);
    }

    /**
     * Admin panel accounts (email and password), each with its role: HQ and
     * the brand manager first, then one manager per demo branch, by brand,
     * each with the brand and branch it runs. An account whose password was
     * changed (My profile) is left out: its one-press sign-in would fail, and
     * its owner closed that door on purpose.
     *
     * @return list<array{name: string, email: string, password: string, role: string, brand: string|null, branch: string|null}>
     */
    public static function admins(): array
    {
        $accounts = self::users([...self::PHONES, ...DemoBranchManagers::phones()], ['roles', 'branches.brand'])
            ->filter(fn (User $user) => $user->email !== null && $user->hasAnyRole([
                Role::HqAdmin->value, Role::BrandManager->value, Role::BranchManager->value,
            ]) && self::keepsDemoPassword($user))
            ->values()
            ->map(function (User $user, int $position): array {
                $role = (string) $user->getRoleNames()->first();
                $branch = $role === Role::BranchManager->value ? $user->branches->first() : null;

                return [
                    'name' => (string) $user->name,
                    'email' => (string) $user->email,
                    'password' => DemoSeeder::PASSWORD,
                    'role' => $role,
                    'brand' => $branch?->brand->localized('name'),
                    'branch' => $branch?->localized('name'),
                    // HQ and brand keep their seeded order; branches follow, brand by brand.
                    'sort' => $branch === null ? sprintf('0-%03d', $position) : sprintf('1-%05d-%s-%s', $branch->brand->sort, $branch->brand->localized('name'), $branch->localized('name')),
                ];
            })
            ->all();

        usort($accounts, fn (array $a, array $b): int => strcmp($a['sort'], $b['sort']));

        return array_map(function (array $account): array {
            unset($account['sort']);

            return $account;
        }, $accounts);
    }

    /**
     * Still signs in with the shared demo password. Cached per password hash
     * (a bcrypt check is slow on purpose, and the page asks on every render),
     * so a changed password is seen at once.
     */
    private static function keepsDemoPassword(User $user): bool
    {
        $hash = (string) $user->password;

        return $hash !== '' && Cache::remember(
            'demo-accounts:password:'.$user->id.':'.sha1($hash),
            now()->addDay(),
            fn (): bool => Hash::check(DemoSeeder::PASSWORD, $hash),
        );
    }

    /**
     * The active users with [$phones], in that order.
     *
     * @param  list<string>|null  $phones  the app accounts when null
     * @param  list<string>  $with
     * @return Collection<int, User>
     */
    private static function users(?array $phones = null, array $with = ['roles']): Collection
    {
        $phones ??= self::PHONES;

        return User::query()
            ->whereIn('phone', $phones)
            ->where('is_active', true)
            ->with($with)
            ->get()
            ->sortBy(fn (User $user) => array_search($user->phone, $phones, true))
            ->values();
    }
}
