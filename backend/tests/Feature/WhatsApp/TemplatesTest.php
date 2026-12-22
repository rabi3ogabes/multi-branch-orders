<?php

use App\Domain\Branches\Models\Company;
use App\Domain\Identity\Enums\Role;
use App\Domain\Notifications\Enums\MessageCategory;
use App\Domain\Notifications\WhatsApp\Models\WhatsAppTemplate;
use App\Domain\Notifications\WhatsApp\WhatsAppTemplates;
use App\Filament\Resources\WhatsAppTemplates\Pages\ListWhatsAppTemplates;
use App\Filament\Resources\WhatsAppTemplates\Pages\ViewWhatsAppTemplate;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Filament\Facades\Filament;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    config([
        'whatsapp.cloud.graph_url' => 'https://graph.facebook.com',
        'whatsapp.cloud.api_version' => 'v23.0',
        'whatsapp.cloud.business_account_id' => '102290129340398',
        'whatsapp.cloud.access_token' => 'EAAG-test-token',
        'whatsapp.default_locale' => 'ar',
    ]);
});

function metaTemplate(string $name, string $language, string $status = 'APPROVED', string $category = 'UTILITY', string $body = 'Hi {{1}}, order {{2}} is on its way.'): array
{
    return [
        'id' => (string) random_int(1000, 9999999),
        'name' => $name,
        'language' => $language,
        'status' => $status,
        'category' => $category,
        'components' => [
            ['type' => 'HEADER', 'format' => 'TEXT', 'text' => 'Order update'],
            ['type' => 'BODY', 'text' => $body],
            ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'text' => 'Track', 'url' => 'https://example.com/t/{{1}}']]],
        ],
    ];
}

function fakeTemplatePages(): void
{
    Http::fake([
        'graph.facebook.com/v23.0/102290129340398/message_templates?after=CURSOR2*' => Http::response([
            'data' => [metaTemplate('order_update', 'en'), metaTemplate('winback', 'ar', 'PENDING', 'MARKETING', 'عرض خاص')],
            'paging' => ['cursors' => ['before' => 'CURSOR2', 'after' => 'END']],
        ]),
        'graph.facebook.com/v23.0/102290129340398/message_templates*' => Http::response([
            'data' => [metaTemplate('order_update', 'ar', body: 'مرحبا {{1}}، طلبك {{2}} في الطريق'), metaTemplate('otp_code', 'en_US', category: 'AUTHENTICATION', body: '{{1}} is your code.')],
            'paging' => [
                'cursors' => ['before' => 'CURSOR1', 'after' => 'CURSOR2'],
                'next' => 'https://graph.facebook.com/v23.0/102290129340398/message_templates?after=CURSOR2&limit=100&fields=id,name,language,status,category,components',
            ],
        ]),
    ]);
}

it('syncs every page of templates from Meta', function () {
    fakeTemplatePages();

    $this->artisan('whatsapp:sync-templates')
        ->expectsOutput('Synced 4 templates (3 approved), retired 0.')
        ->assertSuccessful();

    Http::assertSentCount(2);
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer EAAG-test-token')
        && str_contains($request->url(), 'fields=id%2Cname%2Clanguage%2Cstatus%2Ccategory%2Ccomponents')
        && str_contains($request->url(), 'limit=100'));

    expect(WhatsAppTemplate::count())->toBe(4);
    $template = WhatsAppTemplate::where('name', 'order_update')->where('language', 'ar')->sole();
    expect($template->status)->toBe('APPROVED')
        ->and($template->category)->toBe('UTILITY')
        ->and($template->body_param_count)->toBe(2)
        ->and($template->components)->toHaveCount(3)
        ->and($template->bodyText())->toBe('مرحبا {{1}}، طلبك {{2}} في الطريق')
        ->and($template->synced_at)->not->toBeNull();
});

it('updates on resync, keeps the enabled switch and retires templates Meta dropped', function () {
    WhatsAppTemplate::create(['name' => 'old_promo', 'language' => 'en', 'category' => 'MARKETING', 'status' => 'APPROVED', 'components' => [], 'synced_at' => now()->subDay()]);
    fakeTemplatePages();
    $this->artisan('whatsapp:sync-templates')->assertSuccessful();

    WhatsAppTemplate::where('name', 'order_update')->where('language', 'en')->update(['enabled' => false]);
    $this->travel(1)->hours();
    $this->artisan('whatsapp:sync-templates')->assertSuccessful();

    expect(WhatsAppTemplate::count())->toBe(5)
        ->and(WhatsAppTemplate::where('name', 'old_promo')->value('status'))->toBe('DELETED')
        ->and(WhatsAppTemplate::where('name', 'order_update')->where('language', 'en')->value('enabled'))->toBeFalse()
        ->and(WhatsAppTemplate::where('status', 'DELETED')->count())->toBe(1);
});

it('fails clearly when Meta refuses or the account is not configured', function () {
    Http::fake(['*' => Http::response(['error' => ['message' => 'Invalid OAuth access token.', 'code' => 190]], 401)]);

    $this->artisan('whatsapp:sync-templates')
        ->expectsOutput('Meta refused the template sync: Invalid OAuth access token.')
        ->assertFailed();

    config(['whatsapp.cloud.business_account_id' => null]);
    $this->artisan('whatsapp:sync-templates')->assertFailed();
});

it('syncs every night once WhatsApp is set up, and skips quietly until then', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'whatsapp:sync-templates'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('15 3 * * *')
        ->and($event->filtersPass($this->app))->toBeTrue();

    config(['whatsapp.cloud.access_token' => '']);
    expect($event->filtersPass($this->app))->toBeFalse();

    config(['whatsapp.cloud.access_token' => 'EAAG-test-token', 'whatsapp.cloud.business_account_id' => null]);
    expect($event->filtersPass($this->app))->toBeFalse();
});

it('finds approved, enabled templates with language fallback', function () {
    $make = fn (string $name, string $language, array $extra = []) => WhatsAppTemplate::create([
        'name' => $name, 'language' => $language, 'category' => 'UTILITY', 'status' => 'APPROVED',
        'components' => [['type' => 'BODY', 'text' => 'Hi {{1}}']], 'body_param_count' => 1, ...$extra,
    ]);
    $make('order_update', 'en_US');
    $make('order_update', 'ar');
    $make('only_english', 'en');
    $make('pending', 'en', ['status' => 'PENDING']);
    $make('switched_off', 'en', ['enabled' => false]);
    $make('promo', 'fr', ['category' => 'MARKETING']);

    $templates = app(WhatsAppTemplates::class);

    expect($templates->find('order_update', 'en_US')?->language)->toBe('en_US')
        ->and($templates->find('order_update', 'en')?->language)->toBe('en_US')
        ->and($templates->find('order_update', 'ar')?->language)->toBe('ar')
        ->and($templates->find('order_update', 'de')?->language)->toBe('ar')
        ->and($templates->find('only_english', 'ar')?->language)->toBe('en')
        ->and($templates->find('promo', 'en')?->category)->toBe(MessageCategory::Marketing)
        ->and($templates->find('order_update', 'en')?->bodyParamCount)->toBe(1)
        ->and($templates->find('pending', 'en'))->toBeNull()
        ->and($templates->find('switched_off', 'en'))->toBeNull()
        ->and($templates->find('missing', 'en'))->toBeNull();
});

describe('template manager', function () {
    beforeEach(function () {
        (new RolesSeeder)->run();
        Filament::setCurrentPanel('admin');
        $this->company = Company::factory()->create();
        $this->hq = User::factory()->staff(Role::HqAdmin, $this->company->id)->create()->refresh();
        $this->approved = WhatsAppTemplate::create(['name' => 'order_update', 'language' => 'en', 'category' => 'UTILITY', 'status' => 'APPROVED', 'components' => metaTemplate('order_update', 'en')['components'], 'body_param_count' => 2, 'synced_at' => now()]);
        $this->rejected = WhatsAppTemplate::create(['name' => 'big_promo', 'language' => 'ar', 'category' => 'MARKETING', 'status' => 'REJECTED', 'components' => []]);
    });

    it('lists templates with status filters for HQ admins', function () {
        $this->actingAs($this->hq);

        Livewire::test(ListWhatsAppTemplates::class)
            ->assertCanSeeTableRecords([$this->approved, $this->rejected])
            ->assertTableColumnFormattedStateSet('status', 'Approved', $this->approved)
            ->filterTable('status', 'REJECTED')
            ->assertCanSeeTableRecords([$this->rejected])
            ->assertCanNotSeeTableRecords([$this->approved]);

        $this->get('/admin/whats-app-templates')->assertOk()->assertSee('Sync from Meta');
        $this->get('/admin/whats-app-templates/'.$this->approved->id)->assertOk()->assertSee('Hi {{1}}, order {{2}} is on its way.', false)->assertSee('Track');
    });

    it('switches a template off for the platform', function () {
        $this->actingAs($this->hq);

        Livewire::test(ListWhatsAppTemplates::class)
            ->call('updateTableColumnState', 'enabled', (string) $this->approved->id, false);

        expect($this->approved->refresh()->enabled)->toBeFalse()
            ->and(app(WhatsAppTemplates::class)->find('order_update', 'en'))->toBeNull();
    });

    it('syncs from Meta from the header action', function () {
        fakeTemplatePages();
        $this->actingAs($this->hq);

        Livewire::test(ListWhatsAppTemplates::class)
            ->callAction('sync')
            ->assertNotified('Templates synced');

        expect(WhatsAppTemplate::count())->toBe(5);
    });

    it('reports a failed sync without crashing', function () {
        config(['whatsapp.cloud.access_token' => null]);
        $this->actingAs($this->hq);

        Livewire::test(ListWhatsAppTemplates::class)
            ->callAction('sync')
            ->assertNotified('Sync failed');
    });

    it('is for HQ admins only and read-only', function () {
        $manager = User::factory()->staff(Role::BrandManager, $this->company->id)->create();
        $this->actingAs($manager)->get('/admin/whats-app-templates')->assertForbidden();

        $this->actingAs($this->hq);
        Livewire::test(ViewWhatsAppTemplate::class, ['record' => $this->approved->getRouteKey()])->assertOk();
        $this->get('/admin/whats-app-templates/create')->assertNotFound();
    });
});
