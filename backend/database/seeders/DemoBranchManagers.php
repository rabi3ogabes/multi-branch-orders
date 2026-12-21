<?php

namespace Database\Seeders;

use App\Domain\Branches\Models\Branch;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * One demo manager per demo branch, so the admin sign-in page can offer a
 * one-press sign-in into every branch's own dashboard. West Bay's manager
 * (Faisal) comes from DemoSeeder; this adds the others.
 *
 * Idempotent and safe on a live demo site: a manager who already exists
 * keeps their password (one who changed it drops off the sign-in buttons,
 * see DemoAccounts::admins()) unless $resetPasswords is set, as DemoSeeder
 * does for a full reset. A branch that is not seeded is skipped.
 *
 * Run alone: php artisan db:seed --class=DemoBranchManagers
 */
final class DemoBranchManagers extends Seeder
{
    /** Branch slug => [phone, name, email]. */
    public const MANAGERS = [
        'burger-house-lusail' => ['+97455000011', 'Hamad Al-Kaabi', 'lusail.manager@demo.test'],
        'pizza-roma-the-pearl' => ['+97455000012', 'Maryam Al-Hajri', 'pearl.manager@demo.test'],
        'pizza-roma-al-sadd' => ['+97455000013', 'Ali Al-Khulaifi', 'alsadd.manager@demo.test'],
        'sushi-kumo-msheireb' => ['+97455000014', 'Latifa Al-Obaidli', 'msheireb.manager@demo.test'],
        'sushi-kumo-al-waab' => ['+97455000015', 'Jassim Al-Dosari', 'alwaab.manager@demo.test'],
        'craft-kitchen-west-bay-lagoon' => ['+97455000016', 'Reem Al-Ansari', 'lagoon.manager@demo.test'],
    ];

    /**
     * Their phones, for DemoAccounts.
     *
     * @return list<string>
     */
    public static function phones(): array
    {
        return array_values(array_map(fn (array $manager): string => $manager[0], self::MANAGERS));
    }

    public function run(bool $resetPasswords = false): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data must never be seeded in production.');
        }

        app(TenantContext::class)->bypass(function () use ($resetPasswords): void {
            foreach (self::MANAGERS as $slug => [$phone, $name, $email]) {
                $branch = Branch::withoutGlobalScopes()->where('slug', $slug)->first();
                if ($branch === null) {
                    continue;
                }

                $user = User::query()->firstOrNew(['phone' => $phone]);
                $isNew = ! $user->exists;
                $user->fill([
                    'name' => $name,
                    'email' => $email,
                    'type' => UserType::Staff,
                    'company_id' => $branch->company_id,
                    'locale' => 'ar',
                    'is_active' => true,
                ]);
                if ($isNew || $resetPasswords) {
                    $user->password = DemoSeeder::PASSWORD;
                }
                $user->phone_verified_at ??= CarbonImmutable::now();
                $user->save();

                $user->syncRoles([Role::BranchManager->value]);
                $user->branches()->sync([$branch->id => ['role' => Role::BranchManager->value]]);
            }
        });
    }
}
