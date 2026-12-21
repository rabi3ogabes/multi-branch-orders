<?php

use App\Domain\Demo\DemoAccounts;
use App\Domain\Identity\Enums\Role;
use App\Filament\Pages\Auth\EditProfile;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('admin');
});

it('opens My profile from the user menu, inside the panel', function () {
    $kit = OrderKit::build();
    $this->actingAs(User::factory()->staff(Role::BranchManager, $kit->company->id)->create());

    $this->get(EditProfile::getUrl())
        ->assertOk()
        ->assertSee(__('admin_profile.title'))
        ->assertSee(__('admin_profile.password'))
        ->assertSee('fi-main-sidebar', false);
});

it('changes the password only with the current one', function () {
    $kit = OrderKit::build();
    $user = User::factory()->staff(Role::HqAdmin, $kit->company->id)->create();
    $this->actingAs($user);

    Livewire::test(EditProfile::class)
        ->fillForm(['password' => 'a-new-secret-2026', 'passwordConfirmation' => 'a-new-secret-2026', 'currentPassword' => 'wrong-one'])
        ->call('save')
        ->assertHasFormErrors(['currentPassword']);
    expect(Hash::check('password', (string) $user->refresh()->password))->toBeTrue();

    Livewire::test(EditProfile::class)
        ->fillForm(['password' => 'a-new-secret-2026', 'passwordConfirmation' => 'a-new-secret-2026', 'currentPassword' => 'password'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect(Hash::check('a-new-secret-2026', (string) $user->refresh()->password))->toBeTrue();
});

it('takes a demo account off the sign-in buttons once its password is changed', function () {
    $this->seed(DatabaseSeeder::class);
    config(['platform.otp.fixed_code' => '123456']);
    $onDemoSite = function (Closure $check): void {
        $this->app->detectEnvironment(fn () => 'demo');
        $check(collect(DemoAccounts::admins())->pluck('email'));
        $this->app->detectEnvironment(fn () => 'testing');
    };

    $onDemoSite(fn ($emails) => expect($emails)->toContain('hq@demo.test'));

    $this->actingAs(User::query()->where('email', 'hq@demo.test')->firstOrFail());
    Livewire::test(EditProfile::class)
        ->fillForm(['password' => 'only-the-owner-knows', 'passwordConfirmation' => 'only-the-owner-knows', 'currentPassword' => DemoSeeder::PASSWORD])
        ->call('save')
        ->assertHasNoFormErrors();

    $onDemoSite(fn ($emails) => expect($emails)
        ->not->toContain('hq@demo.test')
        ->toContain('burger.manager@demo.test'));
});
