<?php

use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Impersonation\Impersonation;
use App\Domain\Identity\Models\AuditLog;
use App\Filament\Pages\Auth\EditProfile;
use App\Filament\Resources\Branches\Pages\ListBranches;
use App\Filament\Resources\Brands\Pages\ListBrands;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Support\World;

uses(RefreshDatabase::class);

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->world = World::build();
});

function signedInId(): ?int
{
    $id = auth()->id();

    return $id === null ? null : (int) $id;
}

it('lets HQ sign in as a brand manager from the users list, shows the bar, and comes back', function () {
    $world = $this->world;
    $this->actingAs($world->hq);

    Livewire::test(ListUsers::class)
        ->assertTableActionVisible('signInAs', $world->brandManager)
        ->callTableAction('signInAs', $world->brandManager)
        ->assertRedirect(Filament::getPanel('admin')->getUrl());

    expect(signedInId())->toBe($world->brandManager->id)
        ->and(app(Impersonation::class)->impersonator()?->id)->toBe($world->hq->id);

    $this->get(Filament::getPanel('admin')->getUrl())
        ->assertOk()
        ->assertSee(__('admin_impersonation.bar.viewing_as'))
        ->assertSee($world->brandManager->name)
        ->assertSee($world->brands['a']->name_en)
        ->assertSee(__('admin_impersonation.bar.back'));

    $this->post(route('filament.admin.impersonation.leave'))
        ->assertRedirect(UserResource::getUrl('index'));

    expect(signedInId())->toBe($world->hq->id)
        ->and(app(Impersonation::class)->isActive())->toBeFalse();

    $this->get(Filament::getPanel('admin')->getUrl())
        ->assertOk()
        ->assertDontSee(__('admin_impersonation.bar.viewing_as'));

    expect(AuditLog::query()->orderBy('id')->get(['action', 'actor_id', 'subject_user_id', 'company_id'])->toArray())->toBe([
        ['action' => AuditLog::IMPERSONATION_STARTED, 'actor_id' => $world->hq->id, 'subject_user_id' => $world->brandManager->id, 'company_id' => $world->company->id],
        ['action' => AuditLog::IMPERSONATION_STOPPED, 'actor_id' => $world->hq->id, 'subject_user_id' => $world->brandManager->id, 'company_id' => $world->company->id],
    ]);
});

it('lets HQ sign in as a branch manager from the branch row, and come back', function () {
    $world = $this->world;
    $this->actingAs($world->hq);

    Livewire::test(ListBranches::class)
        ->assertTableActionHidden('signInAs', $world->branches['a2'])
        ->callTableAction('signInAs', $world->branches['a1'], ['user_id' => $world->branchManager->id])
        ->assertHasNoTableActionErrors();

    expect(signedInId())->toBe($world->branchManager->id);

    $this->get(Filament::getPanel('admin')->getUrl())
        ->assertOk()
        ->assertSee($world->branchManager->name)
        ->assertSee($world->branches['a1']->name_en);

    $this->post(route('filament.admin.impersonation.leave'));

    expect(signedInId())->toBe($world->hq->id)
        ->and(AuditLog::query()->where('action', AuditLog::IMPERSONATION_STOPPED)->value('subject_user_id'))->toBe($world->branchManager->id);
});

it('signs in as one of the brand\'s own managers only', function () {
    $world = $this->world;
    $this->actingAs($world->hq);

    // A branch manager's id sent to the brand action is not one of its managers.
    Livewire::test(ListBrands::class)
        ->callTableAction('signInAs', $world->brands['a'], ['user_id' => $world->branchManager->id]);
    expect(signedInId())->toBe($world->hq->id);

    Livewire::test(ListBrands::class)
        ->assertTableActionHidden('signInAs', $world->brands['b'])
        ->callTableAction('signInAs', $world->brands['a'], ['user_id' => $world->brandManager->id]);
    expect(signedInId())->toBe($world->brandManager->id);
});

it('does not let a branch manager sign in as anyone', function () {
    $world = $this->world;
    $this->actingAs($world->branchManager);

    Livewire::test(ListBranches::class)
        ->assertTableActionHidden('signInAs', $world->branches['a1']);

    expect(fn () => app(Impersonation::class)->start($world->branchManager, $world->brandManager))
        ->toThrow(AuthorizationException::class);
    expect(signedInId())->toBe($world->branchManager->id)
        ->and(AuditLog::query()->count())->toBe(0);
});

it('never signs HQ in as another HQ admin, another company, or a non-panel account', function () {
    $world = $this->world;
    $otherHq = User::factory()->staff(Role::HqAdmin, $world->company->id)->create();
    $foreignManager = User::factory()->staff(Role::BrandManager, $world->otherCompany->id)->create();
    $foreignManager->managedBrands()->attach($world->brands['x']);
    $this->actingAs($world->hq);

    Livewire::test(ListUsers::class)
        ->assertTableActionHidden('signInAs', $otherHq)
        ->assertTableActionHidden('signInAs', $world->hq)
        ->assertTableActionHidden('signInAs', $world->staff);

    $impersonation = app(Impersonation::class);
    foreach ([$otherHq, $foreignManager, $world->staff, $world->driver, $world->customer] as $target) {
        expect($impersonation->canImpersonate($world->hq, $target))->toBeFalse();
        expect(fn () => $impersonation->start($world->hq, $target))->toThrow(AuthorizationException::class);
    }

    expect(signedInId())->toBe($world->hq->id)
        ->and(AuditLog::query()->count())->toBe(0);
});

it('cannot sign in as someone else while already viewing as someone', function () {
    $world = $this->world;
    $secondManager = User::factory()->staff(Role::BranchManager, $world->company->id)->create();
    $secondManager->branches()->attach($world->branches['a2'], ['role' => Role::BranchManager->value]);
    $this->actingAs($world->hq);

    $impersonation = app(Impersonation::class);
    $impersonation->start($world->hq, $world->brandManager);

    expect($impersonation->canImpersonate($world->hq, $secondManager))->toBeFalse();
    expect(fn () => $impersonation->start($world->hq, $secondManager))->toThrow(AuthorizationException::class);
    expect(signedInId())->toBe($world->brandManager->id);
});

it('refuses profile, email and password changes while viewing as someone', function () {
    $world = $this->world;
    $manager = $world->branchManager;
    $name = $manager->name;
    $this->actingAs($world->hq);
    app(Impersonation::class)->start($world->hq, $manager);

    $this->get(EditProfile::getUrl())
        ->assertOk()
        ->assertSee(__('admin_impersonation.profile_locked'));

    Livewire::test(EditProfile::class)
        ->fillForm([
            'name' => 'Someone else',
            'email' => 'taken-over@example.test',
            'password' => 'a-new-secret-2026',
            'passwordConfirmation' => 'a-new-secret-2026',
            'currentPassword' => 'password',
        ])
        ->call('save')
        ->assertNotified(__('admin_impersonation.profile_refused'));

    $manager->refresh();
    expect($manager->name)->toBe($name)
        ->and($manager->email)->not->toBe('taken-over@example.test')
        ->and(Hash::check('password', (string) $manager->password))->toBeTrue();
});

it('closes the audit trail when the viewed session signs out', function () {
    $world = $this->world;
    $this->actingAs($world->hq);
    app(Impersonation::class)->start($world->hq, $world->brandManager);

    $this->post(route('filament.admin.auth.logout'));

    $stop = AuditLog::query()->where('action', AuditLog::IMPERSONATION_STOPPED)->sole();
    expect($stop->actor_id)->toBe($world->hq->id)
        ->and($stop->subject_user_id)->toBe($world->brandManager->id)
        ->and($stop->context['reason'] ?? null)->toBe('signed_out');
});
