<?php

use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Drivers\Models\Driver;
use App\Domain\Identity\Enums\Role;
use App\Domain\Marketing\Broadcasts\BroadcastStatus;
use App\Domain\Marketing\Models\Broadcast;
use App\Domain\Marketing\Models\Campaign;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Menu\Models\Category;
use App\Domain\Menu\Models\Product;
use App\Domain\Notifications\Models\NotificationLog;
use App\Domain\Orders\Enums\CouponType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\World;

uses(RefreshDatabase::class);

/*
| Every admin-panel resource, for every panel role: either the role is kept
| out (403), or every record it can list belongs to its own company, brands
| and branches, and every record of another tenant answers 403/404 on its
| edit/view page. Resources are read from the panel, so a new resource is
| covered without touching this file.
*/

beforeEach(function () {
    $this->world = $w = World::build();
    Filament::setCurrentPanel('admin');

    // One record per tenant for the models that World does not create.
    foreach (['a' => $w->company, 'b' => $w->company, 'x' => $w->otherCompany] as $key => $company) {
        $brand = $w->brands[$key];
        $branch = $w->branches["{$key}1"];

        Coupon::query()->create(['company_id' => $company->id, 'brand_id' => $brand->id, 'code' => strtoupper("SEC{$key}"), 'type' => CouponType::Percent, 'value' => 10]);
        Campaign::query()->create(['company_id' => $company->id, 'brand_id' => $brand->id, 'trigger' => 'win_back', 'name' => "Win back {$key}"]);
        Broadcast::query()->create([
            'company_id' => $company->id, 'brand_id' => $brand->id, 'name' => "Treat {$key}", 'segment' => [],
            'variants' => [['key' => 'A', 'weight' => 1, 'copy' => ['en' => ['title' => 'Hi', 'body' => 'Hi'], 'ar' => ['title' => 'أهلا', 'body' => 'أهلا']]]],
            'status' => BroadcastStatus::Draft,
        ]);
        NotificationLog::query()->create([
            'company_id' => $company->id, 'brand_id' => $brand->id, 'branch_id' => $branch->id, 'user_id' => $w->customer->id,
            'event' => 'order.accepted', 'channel' => 'push', 'status' => 'sent', 'cost_minor' => 0, 'currency' => 'SAR',
            'sent_at' => CarbonImmutable::now(),
        ]);
        Driver::query()->create(['user_id' => User::factory()->driver()->create()->id, 'company_id' => $company->id]);
    }
});

/**
 * @return array{company: int, brands: list<int>, branches: list<int>}
 */
function tenantOf(World $w, string $who): array
{
    $company = $w->company->id;
    $branches = fn (string ...$keys) => array_map(fn (string $k) => $w->branches[$k]->id, $keys);

    return match ($who) {
        'hq' => ['company' => $company, 'brands' => [$w->brands['a']->id, $w->brands['b']->id], 'branches' => $branches('a1', 'a2', 'b1', 'b2')],
        'brandManager' => ['company' => $company, 'brands' => [$w->brands['a']->id], 'branches' => $branches('a1', 'a2')],
        'branchManager' => ['company' => $company, 'brands' => [$w->brands['a']->id], 'branches' => $branches('a1')],
    };
}

function tenantColumn(Model $record, string $column): ?int
{
    $value = $record->getAttributes()[$column] ?? null;

    return $value === null ? null : (int) $value;
}

/** Whether a record lies inside the tenant (null = the model has no tenant columns). */
function insideTenant(Model $record, array $tenant): ?bool
{
    $brandId = match (true) {
        $record instanceof Brand => $record->id,
        $record instanceof Product => Category::withoutGlobalScopes()->find($record->category_id)?->brand_id,
        default => tenantColumn($record, 'brand_id'),
    };
    $branchId = $record instanceof Branch ? $record->id : tenantColumn($record, 'branch_id');
    $companyId = match (true) {
        $record instanceof Brand => $record->company_id,
        $record instanceof Branch => Brand::withoutGlobalScopes()->find($record->brand_id)?->company_id,
        default => tenantColumn($record, 'company_id'),
    };

    if ($brandId === null && $branchId === null && $companyId === null) {
        return $record instanceof User ? true : null;
    }

    return ($companyId === null || $companyId === $tenant['company'])
        && ($brandId === null || in_array($brandId, $tenant['brands'], true))
        && ($branchId === null || in_array($branchId, $tenant['branches'], true));
}

/** @return list<class-string<resource>> */
function panelResources(): array
{
    return array_values(Filament::getPanel('admin')->getResources());
}

it('covers every admin resource', function () {
    expect(panelResources())->not->toBeEmpty();
});

it('shows each panel role only its own tenant, and refuses other tenants\' records', function (string $who) {
    $w = $this->world;
    $user = $w->{$who};
    $tenant = tenantOf($w, $who);
    $this->actingAs($user);
    $checked = 0;

    foreach (panelResources() as $resource) {
        $model = $resource::getModel();

        if (! $resource::canViewAny()) {
            $this->get($resource::getUrl('index'))->assertForbidden();

            continue;
        }

        $visible = $resource::getEloquentQuery()->get();
        foreach ($visible as $record) {
            expect(insideTenant($record, $tenant))->not->toBeFalse("{$who} sees {$model} #{$record->getKey()} of another tenant in ".class_basename($resource));
        }

        // Records of other tenants: their pages must not open.
        $foreign = $model::query()->withoutGlobalScopes()->get()
            ->filter(fn (Model $record) => insideTenant($record, $tenant) === false);
        foreach ($foreign as $record) {
            foreach (['edit', 'view'] as $page) {
                if ($resource::hasPage($page)) {
                    $status = $this->get($resource::getUrl($page, ['record' => $record]))->status();
                    expect($status)->toBeIn([403, 404], "{$who} opened {$page} of foreign {$model} #{$record->getKey()}: {$status}");
                    $checked++;
                }
            }
        }
    }

    expect($checked)->toBeGreaterThan(0);
})->with(['hq', 'brandManager', 'branchManager']);

it('keeps another company\'s HQ entirely out of this company', function () {
    $w = $this->world;
    $otherHq = User::factory()->staff(Role::HqAdmin, $w->otherCompany->id)->create();
    $this->actingAs($otherHq);

    foreach (panelResources() as $resource) {
        if (! $resource::canViewAny()) {
            continue;
        }
        foreach ($resource::getEloquentQuery()->get() as $record) {
            $inside = insideTenant($record, ['company' => $w->otherCompany->id, 'brands' => [$w->brands['x']->id], 'branches' => [$w->branches['x1']->id, $w->branches['x2']->id]]);
            expect($inside)->not->toBeFalse(class_basename($resource).' leaks #'.$record->getKey());
        }
    }
});
