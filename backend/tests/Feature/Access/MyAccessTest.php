<?php

use App\Domain\Access\AccessRequests;
use App\Domain\Access\Capabilities;
use App\Domain\Access\Capability;
use App\Domain\Access\Enums\RequestStatus;
use App\Domain\Access\Enums\RequestType;
use App\Domain\Access\Models\AccessRequest;
use App\Domain\Branches\Models\Company;
use App\Domain\Identity\Enums\Role;
use App\Domain\Tenancy\TenantContext;
use App\Filament\Pages\MyAccess;
use App\Filament\Resources\AccessRequests\AccessRequestResource;
use App\Filament\Resources\AccessRequests\Pages\ListAccessRequests;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->kit = OrderKit::build();
    Filament::setCurrentPanel('admin');
    $company = $this->kit->company->id;
    $this->hq = User::factory()->staff(Role::HqAdmin, $company)->create()->refresh();
    $this->brandManager = User::factory()->staff(Role::BrandManager, $company)->create()->refresh();
    $this->brandManager->managedBrands()->attach($this->kit->brand);
    $this->branchManager = User::factory()->staff(Role::BranchManager, $company)->create()->refresh();
    $this->branchManager->branches()->attach($this->kit->north, ['role' => Role::BranchManager->value]);
});

/** @return list<string> the keys of the areas the signed-in account can open */
function availableAreas(User $user): array
{
    test()->actingAs($user);

    return collect(Capabilities::all())->filter(fn (Capability $c): bool => $c->available())->pluck('key')->values()->all();
}

it('lists every area once, each with a name, a hint and a link', function () {
    $this->actingAs($this->hq);
    $keys = collect(Capabilities::all())->pluck('key');

    expect($keys->duplicates())->toBeEmpty();
    foreach (Capabilities::all() as $capability) {
        expect($capability->label())->not->toBe('')
            ->and($capability->hint())->not->toStartWith('admin_access.')
            ->and(__('admin_access.capabilities.'.$capability->key, [], 'ar'))->not->toStartWith('admin_access.')
            ->and($capability->url())->toStartWith('http');
    }
});

it('reads what each role can open from the areas themselves', function () {
    expect(availableAreas($this->hq))->toContain('users', 'app_themes', 'loyalty_rewards', 'branches', 'products');

    $brand = availableAreas($this->brandManager);
    expect($brand)->toContain('brands', 'branches', 'products', 'coupons', 'reports')
        ->not->toContain('users', 'loyalty_rewards', 'app_themes');

    $branch = availableAreas($this->branchManager);
    expect($branch)->toContain('control_tower', 'drive_thru_window', 'branches', 'reports', 'automation_settings')
        ->not->toContain('coupons', 'users', 'loyalty_rewards');
});

it('marks an area the account can open but not change as view only', function () {
    $viewOnly = function (User $user): array {
        test()->actingAs($user);
        app(TenantContext::class)->forget();

        return collect(Capabilities::all())
            ->filter(fn (Capability $c): bool => $c->available() && $c->viewOnly())
            ->map(fn (Capability $c): string => $c->key)
            ->values()
            ->all();
    };

    // A branch manager sees their brand but changes its look through the
    // branch, with HQ's approval.
    expect($viewOnly($this->branchManager))->toBe(['brands']);
    // Logs have no edit page: they are simply theirs to read.
    expect($viewOnly($this->brandManager))->toBe([])
        ->and($viewOnly($this->hq))->toBe([]);

    $this->actingAs($this->branchManager);
    app(TenantContext::class)->forget();
    Livewire::test(MyAccess::class)->assertSee(__('admin_access.page.view_only'));
});

it('shows a branch manager what they manage and what they can ask for', function () {
    $this->actingAs($this->branchManager);

    Livewire::test(MyAccess::class)
        ->assertOk()
        ->assertSee(__('admin_access.page.hero', ['name' => $this->branchManager->name]))
        ->assertSee($this->kit->north->localized('name'))
        ->assertSee(__('admin_access.capabilities.drive_thru_window'))
        ->assertSee(__('admin_access.page.ask_title'))
        ->assertSee(__('admin_access.capabilities.coupons'))
        // HQ's system tools are never offered.
        ->assertDontSee(__('admin_access.capabilities.failed_jobs'));
});

it('sends an access request to HQ and rings their bell', function () {
    $this->actingAs($this->branchManager);

    Livewire::test(MyAccess::class)
        ->callAction('ask', ['message' => 'I run the evening offers.'], ['capability' => 'coupons'])
        ->assertHasNoActionErrors()
        ->assertNotified(__('admin_access.page.sent'));

    $request = AccessRequest::query()->sole();
    expect($request->type)->toBe(RequestType::Access)
        ->and($request->capability)->toBe('coupons')
        ->and($request->status)->toBe(RequestStatus::Pending)
        ->and($request->branch_id)->toBe($this->kit->north->id)
        ->and($request->brand_id)->toBe($this->kit->brand->id)
        ->and($request->message)->toBe('I run the evening offers.')
        ->and($this->hq->notifications()->count())->toBe(1)
        ->and($this->brandManager->notifications()->count())->toBe(0);
});

it('sends a request in the manager’s own words', function () {
    $this->actingAs($this->brandManager);

    Livewire::test(MyAccess::class)
        ->callAction('requestOther', ['subject' => 'A second drive-thru lane', 'message' => 'Weekend queues.'])
        ->assertHasNoActionErrors();

    expect(AccessRequest::query()->sole())
        ->type->toBe(RequestType::Feature)
        ->subject->toBe('A second drive-thru lane')
        ->brand_id->toBe($this->kit->brand->id);
});

it('lets HQ approve or decline with a note, and tells the requester', function () {
    $service = app(AccessRequests::class);
    $this->actingAs($this->branchManager);
    $first = $service->submit($this->branchManager, RequestType::Access, 'Access to Coupons', capability: 'coupons');
    $second = $service->submit($this->branchManager, RequestType::Feature, 'Free delivery weekend');

    $this->actingAs($this->hq);
    Livewire::test(ListAccessRequests::class)
        ->assertCanSeeTableRecords([$first, $second])
        ->callTableAction('approve', $first, ['note' => 'Done: you have Coupons now.'])
        ->callTableAction('decline', $second, ['note' => 'Not this month.'])
        ->assertHasNoTableActionErrors();

    expect($first->refresh())
        ->status->toBe(RequestStatus::Approved)
        ->decided_by->toBe($this->hq->id)
        ->decision_note->toBe('Done: you have Coupons now.')
        ->and($second->refresh()->status)->toBe(RequestStatus::Declined)
        ->and($this->branchManager->notifications()->count())->toBe(2);
});

it('needs a reason to decline', function () {
    $request = app(AccessRequests::class)->submit($this->brandManager, RequestType::Feature, 'More lanes');

    $this->actingAs($this->hq);
    Livewire::test(ListAccessRequests::class)
        ->callTableAction('decline', $request, ['note' => ''])
        ->assertHasTableActionErrors(['note' => 'required']);

    expect($request->refresh()->status)->toBe(RequestStatus::Pending);
});

it('keeps requests between the requester and their HQ', function () {
    $service = app(AccessRequests::class);
    $mine = $service->submit($this->branchManager, RequestType::Feature, 'Mine');
    $theirs = $service->submit($this->brandManager, RequestType::Feature, 'Theirs');

    $this->actingAs($this->branchManager);
    Livewire::test(ListAccessRequests::class)
        ->assertCanSeeTableRecords([$mine])
        ->assertCanNotSeeTableRecords([$theirs])
        ->assertTableActionHidden('approve', $mine)
        ->callTableAction('withdraw', $mine);
    expect($mine->refresh()->status)->toBe(RequestStatus::Withdrawn);

    // A brand manager can't answer, and another company's HQ never sees them.
    expect(fn () => $service->approve($this->brandManager, $theirs))->toThrow(AuthorizationException::class);
    $otherHq = User::factory()->staff(Role::HqAdmin, Company::factory()->create()->id)->create()->refresh();
    expect(AccessRequests::visibleTo($otherHq)->count())->toBe(0)
        ->and(fn () => $service->approve($otherHq, $theirs))->toThrow(AuthorizationException::class);
});

it('refuses requests for someone else’s branch or an HQ-only tool', function () {
    $service = app(AccessRequests::class);
    $this->actingAs($this->branchManager);

    expect(fn () => $service->submit($this->branchManager, RequestType::Feature, 'South', branchId: $this->kit->south->id))
        ->toThrow(ValidationException::class)
        ->and(fn () => $service->submit($this->branchManager, RequestType::Access, 'Jobs', capability: 'failed_jobs'))
        ->toThrow(ValidationException::class);
});

it('counts HQ’s waiting requests in the sidebar', function () {
    app(AccessRequests::class)->submit($this->brandManager, RequestType::Feature, 'One');
    app(AccessRequests::class)->submit($this->branchManager, RequestType::Feature, 'Two');

    $this->actingAs($this->hq);
    expect(AccessRequestResource::getNavigationBadge())->toBe('2');

    Livewire::test(MyAccess::class)
        ->assertSee(trans_choice('admin_access.page.hq_pending', 2, ['count' => 2]));
});

it('opens on its own, without the menu, inside the side panel', function () {
    $this->actingAs($this->brandManager);

    $this->get(MyAccess::getUrl(['panel' => 1]))
        ->assertOk()
        ->assertSee('<base target="_top">', false)
        ->assertSee('sufra-panel:close', false)
        ->assertDontSee('fi-main-sidebar', false);

    $this->get(MyAccess::getUrl())
        ->assertOk()
        ->assertSee('fi-main-sidebar', false)
        ->assertDontSee('<base target="_top">', false);
});
