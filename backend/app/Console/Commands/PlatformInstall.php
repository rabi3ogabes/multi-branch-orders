<?php

namespace App\Console\Commands;

use App\Domain\Branches\Models\Company;
use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Marketing\Campaigns\CampaignDefaults;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * First install on a fresh production database: the roles, the company, its
 * first HQ admin and the default automatic campaigns. Safe to run on every
 * deploy: once a company exists it changes nothing.
 *
 * Values come from options, else config('platform.install.*') (env
 * INSTALL_COMPANY_NAME, INITIAL_ADMIN_EMAIL, INITIAL_ADMIN_PASSWORD …).
 * The password is read, never printed.
 */
class PlatformInstall extends Command
{
    protected $signature = 'platform:install
        {--company= : Company name}
        {--email= : HQ admin email (signs in to /admin)}
        {--name= : HQ admin display name}
        {--timezone= : Company time zone, e.g. Asia/Qatar}
        {--currency= : ISO currency code, e.g. QAR}
        {--if-configured : On a deploy: skip quietly (exit 0) while the install values are not set yet}';

    protected $description = 'Create the company and its first HQ admin on a fresh database (idempotent).';

    public function handle(TenantContext $tenants, CampaignDefaults $campaigns): int
    {
        $this->callSilently('db:seed', ['--class' => RolesSeeder::class, '--force' => true]);

        $existing = $tenants->bypass(fn () => Company::query()->orderBy('id')->first());
        if ($existing instanceof Company) {
            $this->components->info("Already installed: {$existing->name}. Nothing changed.");

            return self::SUCCESS;
        }

        $company = $this->string('company', 'company_name');
        $email = $this->string('email', 'admin_email');
        $name = $this->string('name', 'admin_name') ?? 'HQ Admin';
        $timezone = $this->string('timezone', 'timezone') ?? 'Asia/Riyadh';
        $currency = strtoupper($this->string('currency', null) ?? (string) config('platform.currency'));
        $password = config('platform.install.admin_password');

        $errors = array_filter([
            $company === null ? 'Company name is missing (--company or INSTALL_COMPANY_NAME).' : null,
            $email === null || filter_var($email, FILTER_VALIDATE_EMAIL) === false ? 'A valid admin email is missing (--email or INITIAL_ADMIN_EMAIL).' : null,
            ! is_string($password) || mb_strlen($password) < 12 ? 'INITIAL_ADMIN_PASSWORD must be set and at least 12 characters.' : null,
            ! in_array($timezone, timezone_identifiers_list(), true) ? "Unknown time zone: {$timezone}." : null,
            preg_match('/^[A-Z]{3}$/', $currency) !== 1 ? "Currency must be a 3-letter ISO code, got {$currency}." : null,
        ]);
        if ($errors !== [] && $this->option('if-configured') && ($company === null || $email === null || $password === null)) {
            $this->components->warn('Not installed yet: set INSTALL_COMPANY_NAME, INITIAL_ADMIN_EMAIL and INITIAL_ADMIN_PASSWORD, then run php artisan platform:install.');

            return self::SUCCESS;
        }

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        /** @var string $company */
        /** @var string $email */
        /** @var string $password */
        $tenants->bypass(function () use ($company, $email, $name, $timezone, $currency, $password): void {
            $model = Company::query()->create([
                'name' => $company,
                'slug' => Str::slug($company) ?: 'company',
                'currency' => $currency,
                'timezone' => $timezone,
            ]);

            $admin = User::query()->updateOrCreate(['email' => mb_strtolower($email)], [
                'name' => $name,
                'password' => $password,
                'type' => UserType::Staff,
                'company_id' => $model->id,
                'locale' => 'ar',
                'is_active' => true,
            ]);
            $admin->syncRoles([Role::HqAdmin->value]);
        });

        $campaigns->installAll();

        $this->components->info("Installed {$company}. Sign in at /admin as {$email}; the password is INITIAL_ADMIN_PASSWORD.");

        return self::SUCCESS;
    }

    private function string(string $option, ?string $configKey): ?string
    {
        $value = $this->option($option);
        if (! is_string($value) || trim($value) === '') {
            $value = $configKey === null ? null : config("platform.install.{$configKey}");
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
