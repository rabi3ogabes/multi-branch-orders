<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Menu\Models\BranchProduct;
use App\Domain\Menu\Models\Product;
use App\Domain\Tenancy\TenantContext;
use App\Domain\Tenancy\TenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\World;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->world = World::build();
});

function slugs(iterable $models): array
{
    $slugs = collect($models)->pluck('slug')->sort()->values()->all();

    return $slugs;
}

it('shows HQ every brand and branch of its own company and nothing of another company', function () {
    $this->actingAs($this->world->hq);

    expect(slugs(Brand::all()))->toBe(['brand-a', 'brand-b'])
        ->and(slugs(Branch::all()))->toBe(['branch-a1', 'branch-a2', 'branch-b1', 'branch-b2']);
});

it('limits a brand manager to their brand and its branches', function () {
    $this->actingAs($this->world->brandManager);

    expect(slugs(Brand::all()))->toBe(['brand-a'])
        ->and(slugs(Branch::all()))->toBe(['branch-a1', 'branch-a2'])
        ->and(Product::pluck('id')->all())->toBe([$this->world->products['a']->id]);
});

it('limits branch staff to their own branch', function (string $user, string $branch) {
    $this->actingAs($this->world->{$user});

    expect(slugs(Branch::all()))->toBe([$branch])
        ->and(slugs(Brand::all()))->toBe(['brand-a']);
})->with([
    'branch manager' => ['branchManager', 'branch-a1'],
    'branch staff' => ['staff', 'branch-a2'],
]);

it('cannot load another tenant\'s branch by id', function () {
    $this->actingAs($this->world->branchManager);

    expect(Branch::find($this->world->branches['a2']->id))->toBeNull()
        ->and(Branch::find($this->world->branches['x1']->id))->toBeNull()
        ->and(Branch::find($this->world->branches['a1']->id))->not->toBeNull();
});

it('scopes branch overrides to the staff member\'s branches', function () {
    foreach (['a1', 'a2'] as $key) {
        BranchProduct::create([
            'branch_id' => $this->world->branches[$key]->id,
            'product_id' => $this->world->products['a']->id,
            'is_available' => false,
        ]);
    }

    $this->actingAs($this->world->staff);

    expect(BranchProduct::pluck('branch_id')->all())->toBe([$this->world->branches['a2']->id]);
});

it('does not restrict customers, drivers or system code', function () {
    $total = Branch::withoutGlobalScope(TenantScope::class)->count();

    $this->actingAs($this->world->customer);
    expect(Branch::count())->toBe($total);

    $this->actingAs($this->world->driver);
    expect(Branch::count())->toBe($total);

    $this->actingAs($this->world->staff);
    expect(app(TenantContext::class)->bypass(fn () => Branch::count()))->toBe($total)
        ->and(Branch::count())->toBe(1);
});

it('authorizes changes by role', function () {
    $w = $this->world;
    $a1 = $w->branches['a1'];
    $b1 = $w->branches['b1'];

    expect($w->hq->can('update', $b1))->toBeTrue()
        ->and($w->hq->can('create', Brand::class))->toBeTrue()
        ->and($w->brandManager->can('update', $a1))->toBeTrue()
        ->and($w->brandManager->can('update', $b1))->toBeFalse()
        ->and($w->brandManager->can('create', Brand::class))->toBeFalse()
        ->and($w->branchManager->can('update', $a1))->toBeTrue()
        ->and($w->branchManager->can('update', $w->branches['a2']))->toBeFalse()
        ->and($w->staff->can('update', $w->branches['a2']))->toBeFalse()
        ->and($w->staff->can('operate', $w->branches['a2']))->toBeTrue()
        ->and($w->customer->can('update', $a1))->toBeFalse()
        ->and($w->brandManager->can('update', $w->products['a']))->toBeTrue()
        ->and($w->brandManager->can('update', $w->products['b']))->toBeFalse()
        ->and($w->branchManager->can('update', $w->products['a']))->toBeFalse();
});

it('keeps HQ of one company away from another company', function () {
    $this->actingAs($this->world->hq);

    expect($this->world->hq->can('update', $this->world->branches['x1']))->toBeFalse()
        ->and($this->world->hq->can('update', $this->world->brands['x']))->toBeFalse();
});

it('lets only panel roles into the admin panel', function () {
    $panel = filament()->getPanel('admin');

    expect($this->world->hq->canAccessPanel($panel))->toBeTrue()
        ->and($this->world->brandManager->canAccessPanel($panel))->toBeTrue()
        ->and($this->world->branchManager->canAccessPanel($panel))->toBeTrue()
        ->and($this->world->staff->canAccessPanel($panel))->toBeFalse()
        ->and($this->world->customer->canAccessPanel($panel))->toBeFalse()
        ->and($this->world->driver->canAccessPanel($panel))->toBeFalse();
});
