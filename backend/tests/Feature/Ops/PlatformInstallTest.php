<?php

use App\Domain\Branches\Models\Company;
use App\Domain\Identity\Enums\Role;
use App\Domain\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'platform.install.company_name' => 'Dhawq Group',
        'platform.install.admin_email' => 'Owner@Example.com',
        'platform.install.admin_password' => 'a-long-generated-secret',
        'platform.install.timezone' => 'Asia/Qatar',
    ]);
});

function companies(): int
{
    return app(TenantContext::class)->bypass(fn () => Company::query()->count());
}

it('creates the company and its first HQ admin from config', function () {
    $this->artisan('platform:install', ['--currency' => 'qar'])
        ->expectsOutputToContain('Installed Dhawq Group')
        ->doesntExpectOutputToContain('a-long-generated-secret')
        ->assertSuccessful();

    $company = app(TenantContext::class)->bypass(fn () => Company::query()->sole());
    expect($company->name)->toBe('Dhawq Group')
        ->and($company->slug)->toBe('dhawq-group')
        ->and($company->currency)->toBe('QAR')
        ->and($company->timezone)->toBe('Asia/Qatar');

    $admin = User::query()->where('email', 'owner@example.com')->sole();
    expect($admin->company_id)->toBe($company->id)
        ->and($admin->hasRole(Role::HqAdmin->value))->toBeTrue()
        ->and(Hash::check('a-long-generated-secret', (string) $admin->password))->toBeTrue();
});

it('changes nothing once a company exists', function () {
    $this->artisan('platform:install')->assertSuccessful();
    config(['platform.install.company_name' => 'Another Name']);

    $this->artisan('platform:install')->expectsOutputToContain('Already installed')->assertSuccessful();

    expect(companies())->toBe(1);
});

it('refuses a missing or short password and a bad time zone', function () {
    config(['platform.install.admin_password' => 'short', 'platform.install.timezone' => 'Mars/Base']);

    $this->artisan('platform:install')
        ->expectsOutputToContain('INITIAL_ADMIN_PASSWORD must be set')
        ->expectsOutputToContain('Unknown time zone')
        ->assertFailed();

    expect(companies())->toBe(0);
});

it('skips quietly on a deploy until the install values are set', function () {
    config(['platform.install.company_name' => null, 'platform.install.admin_email' => null]);

    $this->artisan('platform:install', ['--if-configured' => true])
        ->expectsOutputToContain('Not installed yet')
        ->assertSuccessful();

    expect(companies())->toBe(0);
});

it('still refuses a bad value on a deploy once the values are set', function () {
    config(['platform.install.admin_password' => 'short']);

    $this->artisan('platform:install', ['--if-configured' => true])->assertFailed();
});
