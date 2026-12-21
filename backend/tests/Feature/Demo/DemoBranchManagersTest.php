<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Demo\DemoAccounts;
use App\Domain\Identity\Enums\Role;
use App\Filament\Pages\Auth\Login;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoBranchManagers;
use Database\Seeders\DemoSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    config(['platform.otp.fixed_code' => '123456']);
    Filament::setCurrentPanel('admin');
});

it('gives every demo branch its own demo manager', function () {
    $branches = Branch::withoutGlobalScopes()->where('is_active', true)->get();
    expect($branches)->toHaveCount(7);

    foreach ($branches as $branch) {
        $managers = User::query()
            ->whereHas('branches', fn ($q) => $q->whereKey($branch->id))
            ->get()
            ->filter(fn (User $user): bool => $user->hasRole(Role::BranchManager->value));

        expect($managers)->toHaveCount(1, "{$branch->slug} has no demo manager");
    }
});

it('lists each branch\'s manager on the admin sign-in, brand by brand, on a demo site only', function () {
    $this->app->detectEnvironment(fn () => 'demo');

    $admins = DemoAccounts::admins();
    $managers = array_values(array_filter($admins, fn (array $a): bool => $a['role'] === Role::BranchManager->value));

    expect(array_slice(array_column($admins, 'email'), 0, 2))->toBe(['hq@demo.test', 'burger.manager@demo.test'])
        ->and($managers)->toHaveCount(7)
        ->and(array_filter($managers, fn (array $a): bool => $a['brand'] === null || $a['branch'] === null))->toBe([])
        ->and(array_unique(array_column($managers, 'brand')))->toHaveCount(4);

    $page = Livewire::test(Login::class)->assertSee('Demo accounts');
    foreach ($managers as $manager) {
        $page->assertSee($manager['branch'])->assertSee($manager['name']);
    }

    // A branch's button signs in as its manager, straight onto that branch's board.
    $lusail = array_search('lusail.manager@demo.test', array_column($admins, 'email'), true);
    $page->call('demoLogin', $lusail)->assertRedirect();
    expect(auth()->user()?->email)->toBe('lusail.manager@demo.test');

    $this->get('/admin')->assertOk()->assertSee('Lusail');

    // Outside a demo site: no accounts, no buttons.
    auth()->logout();
    $this->app->detectEnvironment(fn () => 'production');
    Livewire::test(Login::class)
        ->assertDontSee('Demo accounts')
        ->assertDontSee('lusail.manager@demo.test');
});

it('drops a demo manager whose password was changed', function () {
    $this->app->detectEnvironment(fn () => 'demo');
    User::where('email', 'pearl.manager@demo.test')->sole()->update(['password' => 'a-new-private-password']);

    $emails = array_column(DemoAccounts::admins(), 'email');

    expect($emails)->not->toContain('pearl.manager@demo.test')
        ->and($emails)->toContain('alsadd.manager@demo.test');
});

it('adds the missing managers on a live site without resetting a changed password', function () {
    $pearl = User::where('email', 'pearl.manager@demo.test')->sole();
    $pearl->update(['password' => 'a-new-private-password']);
    User::where('email', 'alwaab.manager@demo.test')->sole()->delete();

    $this->seed(DemoBranchManagers::class);

    expect(Hash::check('a-new-private-password', (string) $pearl->fresh()?->password))->toBeTrue()
        ->and(Hash::check(DemoSeeder::PASSWORD, (string) User::where('email', 'alwaab.manager@demo.test')->sole()->password))->toBeTrue();
});
