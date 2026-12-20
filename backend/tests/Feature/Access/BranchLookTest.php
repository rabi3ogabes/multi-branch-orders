<?php

use App\Domain\Access\AccessRequests;
use App\Domain\Access\Enums\RequestStatus;
use App\Domain\Access\Enums\RequestType;
use App\Domain\Access\Models\AccessRequest;
use App\Domain\Branding\BranchLook;
use App\Domain\Identity\Enums\Role;
use App\Filament\Resources\AccessRequests\Pages\ListAccessRequests;
use App\Filament\Resources\Branches\Pages\EditBranch;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->kit = OrderKit::build();
    Filament::setCurrentPanel('admin');
    $company = $this->kit->company->id;
    $this->kit->brand->update(['colors' => ['primary' => '#C8102E', 'secondary' => '#111111'], 'logo_path' => 'brands/logo.png']);
    $this->hq = User::factory()->staff(Role::HqAdmin, $company)->create()->refresh();
    $this->brandManager = User::factory()->staff(Role::BrandManager, $company)->create()->refresh();
    $this->brandManager->managedBrands()->attach($this->kit->brand);
    $this->branchManager = User::factory()->staff(Role::BranchManager, $company)->create()->refresh();
    $this->branchManager->branches()->attach($this->kit->north, ['role' => Role::BranchManager->value]);
});

function storefrontBrand(): array
{
    return test()->withHeader('Accept-Language', 'en')
        ->getJson('/api/v1/brands/burger-house/storefront?lat='.OrderKit::HOME['lat'].'&lng='.OrderKit::HOME['lng'])
        ->assertOk()
        ->json('data.brand');
}

it('follows the brand until the branch has its own look', function () {
    $brand = storefrontBrand();
    expect($brand['colors'])->toBe(['primary' => '#C8102E', 'secondary' => '#111111'])
        ->and($brand['logo_url'])->toEndWith('storage/brands/logo.png');

    $this->kit->north->update(['colors' => ['primary' => '#0B6E5F'], 'logo_path' => 'branches/north.png', 'tagline_en' => 'Open late in the north']);

    $brand = storefrontBrand();
    // Only what the branch set changes; the rest still follows the brand.
    expect($brand['colors'])->toBe(['primary' => '#0B6E5F', 'secondary' => '#111111'])
        ->and($brand['logo_url'])->toEndWith('storage/branches/north.png')
        ->and($brand['tagline'])->toBe('Open late in the north')
        ->and($brand['name'])->toBe($this->kit->brand->name_en);
});

it('lets whoever manages the brand change a branch look at once', function () {
    $this->actingAs($this->brandManager);

    Livewire::test(EditBranch::class, ['record' => $this->kit->north->getRouteKey()])
        ->callAction('look', ['colors' => ['primary' => '#0b6e5f'], 'tagline_en' => '  Fresh at the north  '])
        ->assertHasNoActionErrors()
        ->assertNotified(__('admin_access.look.saved'));

    expect($this->kit->north->refresh())
        ->colors->toBe(['primary' => '#0B6E5F'])
        ->tagline_en->toBe('Fresh at the north')
        ->and(AccessRequest::query()->count())->toBe(0);
});

it('sends a branch manager’s look to HQ, and puts it live when approved', function () {
    $this->actingAs($this->branchManager);

    Livewire::test(EditBranch::class, ['record' => $this->kit->north->getRouteKey()])
        ->callAction('look', ['colors' => ['primary' => '#0B6E5F', 'secondary' => '#F2E8D5']])
        ->assertHasNoActionErrors()
        ->assertNotified(__('admin_access.look.sent'));

    // Nothing changes for customers yet.
    expect($this->kit->north->refresh()->colors)->toBeNull()
        ->and(storefrontBrand()['colors']['primary'])->toBe('#C8102E');

    $request = AccessRequest::query()->sole();
    expect($request->type)->toBe(RequestType::BranchLook)
        ->and($request->branch_id)->toBe($this->kit->north->id)
        ->and($this->hq->notifications()->count())->toBe(1);

    $this->actingAs($this->hq);
    // HQ sees the requested look beside the current one before approving.
    expect(view('filament.access.look-preview', ['request' => $request])->render())
        ->toContain(__('admin_access.look.preview_new'), '#0B6E5F', '#C8102E');
    Livewire::test(ListAccessRequests::class)
        ->callTableAction('approve', $request, ['note' => 'Looks great.'])
        ->assertHasNoTableActionErrors();

    expect($request->refresh()->status)->toBe(RequestStatus::Approved)
        ->and($this->kit->north->refresh()->colors)->toBe(['primary' => '#0B6E5F', 'secondary' => '#F2E8D5'])
        ->and(storefrontBrand()['colors']['primary'])->toBe('#0B6E5F')
        ->and($this->branchManager->notifications()->count())->toBe(1);
});

it('drops a declined look and the pictures uploaded for it', function () {
    Storage::disk('public')->put('branches/new-logo.png', 'png');
    $request = app(BranchLook::class)->propose($this->branchManager, $this->kit->north, ['logo_path' => 'branches/new-logo.png']);

    app(AccessRequests::class)->decline($this->hq, $request, 'Keep the brand logo.');

    expect($this->kit->north->refresh()->logo_path)->toBeNull();
    Storage::disk('public')->assertMissing('branches/new-logo.png');
});

it('keeps one look waiting per manager: a newer one replaces it', function () {
    $look = app(BranchLook::class);
    $first = $look->propose($this->branchManager, $this->kit->north, ['colors' => ['primary' => '#111111']]);
    $second = $look->propose($this->branchManager, $this->kit->north, ['colors' => ['primary' => '#222222']]);

    expect($first->refresh()->status)->toBe(RequestStatus::Withdrawn)
        ->and($second->status)->toBe(RequestStatus::Pending)
        ->and($look->pendingFor($this->kit->north))->toHaveCount(1);
});

it('keeps a branch manager to their own branch, and ignores bad colours', function () {
    expect(fn () => app(BranchLook::class)->propose($this->branchManager, $this->kit->south, ['tagline_en' => 'x']))
        ->toThrow(AuthorizationException::class);

    expect(BranchLook::clean(['colors' => ['primary' => 'red', 'secondary' => '#abcdef']])['colors'])
        ->toBe(['secondary' => '#ABCDEF']);
});
