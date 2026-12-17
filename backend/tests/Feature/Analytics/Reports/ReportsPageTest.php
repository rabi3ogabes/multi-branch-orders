<?php

use App\Domain\Analytics\Reports\ReportAccess;
use App\Domain\Analytics\Reports\ReportCatalog;
use App\Domain\Branches\Models\Branch;
use App\Domain\Branches\Models\Brand;
use App\Domain\Branches\Models\Company;
use App\Domain\Identity\Enums\Role;
use App\Filament\Pages\Reports;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Analytics\Reports\ReportWorld;

uses(RefreshDatabase::class);

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-16 10:00:00');
    Filament::setCurrentPanel('admin');
    $this->w = ReportWorld::build();
    $kit = $this->w->kit;
    $this->hq = User::factory()->staff(Role::HqAdmin, $kit->company->id)->create()->refresh();
    $this->brandManager = User::factory()->staff(Role::BrandManager, $kit->company->id)->create()->refresh();
    $this->brandManager->managedBrands()->attach($kit->brand);
    $this->branchManager = $kit->manager($kit->north);

    $other = Company::factory()->create();
    $this->foreign = Branch::factory()->for(Brand::factory()->for($other)->create(['slug' => 'foreign']))->create(['slug' => 'foreign-1']);
    $this->query = ['from' => ReportWorld::FROM, 'to' => ReportWorld::TO];
});

afterEach(fn () => CarbonImmutable::setTestNow());

it('opens for HQ, brand and branch managers only', function () {
    $this->actingAs($this->hq)->get('/admin/reports')->assertOk()->assertSee(__('reports.page.title'));
    $this->actingAs($this->brandManager)->get('/admin/reports')->assertOk();
    $this->actingAs($this->branchManager)->get('/admin/reports')->assertOk();

    $this->actingAs($this->w->kit->northStaff)->get('/admin/reports')->assertForbidden();
});

it('renders every report with its figures for HQ', function () {
    $this->actingAs($this->hq);

    foreach (ReportCatalog::keys() as $key) {
        $this->get('/admin/reports?'.http_build_query([...$this->query, 'report' => $key]))
            ->assertOk()
            ->assertSee(__('reports.reports.'.$key.'.title'));
    }

    $this->get('/admin/reports?'.http_build_query([...$this->query, 'report' => 'sales_brand']))
        ->assertSee('Pizza Palace')
        ->assertSee('SAR 292.00');
});

it('scopes each role to what it may see', function () {
    $access = app(ReportAccess::class);
    $kit = $this->w->kit;

    expect($access->filterFor($this->hq, ReportWorld::FROM, ReportWorld::TO)->branchIds)->toBe([$kit->north->id, $kit->south->id, $this->w->east->id])
        ->and($access->filterFor($this->brandManager, ReportWorld::FROM, ReportWorld::TO)->branchIds)->toBe([$kit->north->id, $kit->south->id])
        ->and($access->filterFor($this->branchManager, ReportWorld::FROM, ReportWorld::TO)->branchIds)->toBe([$kit->north->id])
        // Asking for what is out of scope falls back to the user's own scope.
        ->and($access->filterFor($this->branchManager, ReportWorld::FROM, ReportWorld::TO, branchId: $kit->south->id)->branchIds)->toBe([$kit->north->id])
        ->and($access->filterFor($this->brandManager, ReportWorld::FROM, ReportWorld::TO, brandId: $this->w->pizza->id)->branchIds)->toBe([$kit->north->id, $kit->south->id])
        ->and($access->filterFor($this->hq, ReportWorld::FROM, ReportWorld::TO, branchId: $this->foreign->id)->branchIds)->toHaveCount(3)
        ->and($access->filterFor($this->hq, ReportWorld::FROM, ReportWorld::TO, brandId: $this->w->pizza->id)->branchIds)->toBe([$this->w->east->id])
        ->and($access->allowed($kit->northStaff)['branches'])->toBe([]);

    // On the page: the brand manager never sees the pizza brand's sales.
    $this->actingAs($this->brandManager);
    $page = Livewire::withQueryParams([...$this->query, 'report' => 'sales_brand', 'brand' => (string) $this->w->pizza->id])->test(Reports::class);
    expect($page->get('brand'))->toBe('')
        ->and($page->instance()->result()->totals['revenue'])->toBe(5000 + 6200 + 5000 + 5000);

    $this->actingAs($this->branchManager);
    $page = Livewire::withQueryParams([...$this->query, 'branch' => (string) $kit->south->id])->test(Reports::class);
    expect($page->get('branch'))->toBe('')
        ->and($page->instance()->result()->totals['revenue'])->toBe(5000 + 6200 + 5000);
});

it('switches reports, presets and filters', function () {
    $this->actingAs($this->hq);
    $kit = $this->w->kit;

    $page = Livewire::withQueryParams($this->query)->test(Reports::class)
        ->assertSet('report', 'sales_branch')
        ->call('showReport', 'cancellations')
        ->assertSet('report', 'cancellations')
        ->assertSee('Out of stock')
        ->set('branch', (string) $kit->north->id);
    expect($page->instance()->result()->totals['orders'])->toBe(2);

    $page->call('showReport', 'nope')->assertSet('report', ReportCatalog::DEFAULT)
        ->call('preset', 'last_month')
        ->assertSet('from', '2026-11-01')
        ->assertSet('to', '2026-11-30')
        ->call('preset', 'today')
        ->assertSet('from', '2026-12-16');

    // Choosing another brand drops a branch of a different brand.
    $page->set('brand', (string) $this->w->pizza->id)->assertSet('branch', '');
});

it('exports the report on screen as CSV and XLSX downloads', function () {
    $this->actingAs($this->hq);

    Livewire::withQueryParams([...$this->query, 'report' => 'product_mix'])->test(Reports::class)
        ->callAction('exportCsv')
        ->assertFileDownloaded('product-mix_2026-12-07_2026-12-13.csv');

    Livewire::withQueryParams([...$this->query, 'report' => 'product_mix'])->test(Reports::class)
        ->callAction('exportXlsx')
        ->assertFileDownloaded('product-mix_2026-12-07_2026-12-13.xlsx');
});

it('shows headline cards against the previous period', function () {
    $this->actingAs($this->hq);
    $cards = collect(Livewire::withQueryParams($this->query)->test(Reports::class)->instance()->cards())->keyBy('key');

    expect($cards['revenue']['value'])->toBe('SAR 292.00')
        ->and($cards['orders']['value'])->toBe('9')
        // N5 (99.00, the previous week's last minute) is the only earlier revenue.
        ->and($cards['revenue']['delta'])->toBe(round((29200 - 9900) * 100 / 9900, 1));
});
