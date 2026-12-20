<?php

use App\Domain\Identity\Enums\Role;
use App\Domain\Integrations\IntegrationChannel;
use App\Domain\Integrations\Integrations;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Notifications\Push\FcmPushSender;
use App\Filament\Resources\Integrations\IntegrationResource;
use App\Filament\Resources\Integrations\Pages\CreateIntegration;
use App\Filament\Resources\Integrations\Pages\EditIntegration;
use App\Filament\Resources\Integrations\Pages\ListIntegrations;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

function whatsAppSettings(array $overrides = []): array
{
    return [
        'phone_number_id' => '1098765',
        'business_account_id' => '2087654',
        'access_token' => 'EAAG-secret-token',
        'app_secret' => 'app-secret',
        'verify_token' => 'verify-me',
        'display_number' => '+97450000000',
        'api_version' => 'v23.0',
        ...$overrides,
    ];
}

function serviceAccountJson(): string
{
    $config = tempnam(sys_get_temp_dir(), 'cnf');
    file_put_contents($config, "[req]\ndistinguished_name=dn\n[dn]\n");
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'config' => $config]);
    openssl_pkey_export($key, $pem, null, ['config' => $config]);

    return json_encode([
        'type' => 'service_account',
        'project_id' => 'sufra-test',
        'client_email' => 'push@sufra-test.iam.gserviceaccount.com',
        'private_key' => $pem,
        'token_uri' => 'https://oauth2.googleapis.com/token',
    ]);
}

it('stores provider settings encrypted', function () {
    Integration::create(['channel' => 'whatsapp', 'driver' => 'whatsapp_cloud', 'name' => 'Meta', 'settings' => whatsAppSettings()]);

    $raw = (string) DB::table('integrations')->value('settings');
    expect($raw)->not->toContain('EAAG-secret-token')
        ->and(Integration::sole()->settings['access_token'])->toBe('EAAG-secret-token');
});

it('keeps one provider in use per channel', function () {
    $first = Integration::create(['channel' => 'email', 'driver' => 'smtp', 'name' => 'A', 'settings' => ['host' => 'a'], 'is_active' => true]);
    $second = Integration::create(['channel' => 'email', 'driver' => 'smtp', 'name' => 'B', 'settings' => ['host' => 'b'], 'is_active' => true]);
    $maps = Integration::create(['channel' => 'maps', 'driver' => 'google_maps', 'name' => 'G', 'settings' => ['api_key' => 'k'], 'is_active' => true]);

    expect($first->refresh()->is_active)->toBeFalse()
        ->and($second->refresh()->is_active)->toBeTrue()
        ->and($maps->refresh()->is_active)->toBeTrue();
});

it('puts the active provider in place of the server settings, and back when it is switched off', function () {
    config(['whatsapp.driver' => 'log', 'whatsapp.cloud.access_token' => null, 'mail.default' => 'log']);
    $integrations = app(Integrations::class);

    $whatsapp = Integration::create(['channel' => 'whatsapp', 'driver' => 'whatsapp_cloud', 'name' => 'Meta', 'settings' => whatsAppSettings(), 'is_active' => true]);
    Integration::create(['channel' => 'email', 'driver' => 'smtp', 'name' => 'Office', 'is_active' => true, 'settings' => [
        'host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'tls', 'username' => 'orders@sufra.qa', 'password' => 'pw', 'from_address' => 'orders@sufra.qa', 'from_name' => 'Sufra',
    ]]);
    $integrations->apply();

    expect(config('whatsapp.driver'))->toBe('cloud')
        ->and(config('whatsapp.cloud.access_token'))->toBe('EAAG-secret-token')
        ->and(config('whatsapp.cloud.verify_token'))->toBe('verify-me')
        ->and(config('whatsapp.display_number'))->toBe('+97450000000')
        ->and(config('mail.default'))->toBe('smtp')
        ->and(config('mail.mailers.smtp.host'))->toBe('smtp.office365.com')
        ->and(config('mail.mailers.smtp.scheme'))->toBe('smtp')
        ->and(config('mail.from.address'))->toBe('orders@sufra.qa');

    $whatsapp->update(['is_active' => false]);
    $integrations->apply();

    expect(config('whatsapp.driver'))->toBe('log')
        ->and(config('whatsapp.cloud.access_token'))->toBeNull()
        ->and(config('mail.default'))->toBe('smtp');
});

it('reaches queued jobs without a restart', function () {
    config(['whatsapp.driver' => 'log']);
    Integration::create(['channel' => 'whatsapp', 'driver' => 'whatsapp_cloud', 'name' => 'Meta', 'settings' => whatsAppSettings(), 'is_active' => true]);

    dispatch(function () {
        expect(config('whatsapp.driver'))->toBe('cloud');
    });
});

it('lets Firebase take the service account JSON itself', function () {
    Http::fake(['oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.token', 'expires_in' => 3600])]);

    (new FcmPushSender(app(Cache::class), 'sufra-test', serviceAccountJson()))->verify();

    Http::assertSent(fn (Request $r) => $r->url() === 'https://oauth2.googleapis.com/token' && str_contains((string) $r['assertion'], '.'));
});

describe('admin', function () {
    beforeEach(function () {
        $this->kit = OrderKit::build();
        Filament::setCurrentPanel('admin');
        $this->hq = User::factory()->staff(Role::HqAdmin, $this->kit->company->id)->create()->refresh();
    });

    it('is for HQ admins only', function () {
        $manager = User::factory()->staff(Role::BranchManager, $this->kit->company->id)->create()->refresh();
        $this->actingAs($manager)->get(IntegrationResource::getUrl('index'))->assertForbidden();

        $this->actingAs($this->hq)->get(IntegrationResource::getUrl('index'))->assertOk()->assertSee(__('integrations.subheading'));
    });

    it('adds an e-mail provider and switches it on', function () {
        $this->actingAs($this->hq);

        Livewire::test(CreateIntegration::class)
            ->fillForm(['channel' => 'email'])
            ->assertFormSet(['driver' => 'smtp'])
            ->fillForm([
                'name' => 'Office 365',
                'is_active' => true,
                'settings' => ['host' => 'smtp.office365.com', 'port' => 587, 'encryption' => 'tls', 'username' => 'orders@sufra.qa', 'password' => 'secret-pw', 'from_address' => 'orders@sufra.qa', 'from_name' => 'Sufra'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $integration = Integration::sole();
        expect($integration->channel)->toBe(IntegrationChannel::Email)
            ->and($integration->is_active)->toBeTrue()
            ->and($integration->settings['password'])->toBe('secret-pw');
    });

    it('refuses a Firebase key that is not a service account', function () {
        $this->actingAs($this->hq);

        Livewire::test(CreateIntegration::class)
            ->fillForm(['channel' => 'push', 'name' => 'Firebase', 'settings' => ['service_account' => '{"hello":"world"}']])
            ->call('create')
            ->assertHasFormErrors(['settings.service_account']);
    });

    it('never sends secrets back to the browser, and keeps them when left empty', function () {
        $this->actingAs($this->hq);
        $integration = Integration::create(['channel' => 'whatsapp', 'driver' => 'whatsapp_cloud', 'name' => 'Meta', 'settings' => whatsAppSettings()]);

        Livewire::test(EditIntegration::class, ['record' => $integration->getRouteKey()])
            ->assertFormSet(['settings.access_token' => null, 'settings.app_secret' => null, 'settings.phone_number_id' => '1098765'])
            ->assertDontSee('EAAG-secret-token')
            ->fillForm(['name' => 'Meta (live)', 'settings.display_number' => '+97455555555'])
            ->call('save')
            ->assertHasNoFormErrors();

        $integration->refresh();
        expect($integration->name)->toBe('Meta (live)')
            ->and($integration->settings['access_token'])->toBe('EAAG-secret-token')
            ->and($integration->settings['app_secret'])->toBe('app-secret')
            ->and($integration->settings['display_number'])->toBe('+97455555555');
    });

    it('checks WhatsApp against Meta and keeps the outcome', function () {
        $this->actingAs($this->hq);
        Http::fake(['graph.facebook.com/v23.0/1098765*' => Http::response(['verified_name' => 'Sufra', 'display_phone_number' => '+974 5000 0000'])]);
        $integration = Integration::create(['channel' => 'whatsapp', 'driver' => 'whatsapp_cloud', 'name' => 'Meta', 'settings' => whatsAppSettings()]);

        Livewire::test(ListIntegrations::class)->callTableAction('check', $integration)->assertNotified();

        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer EAAG-secret-token'));
        $integration->refresh();
        expect($integration->check_ok)->toBeTrue()
            ->and($integration->check_message)->toContain('Sufra')
            ->and($integration->checked_at)->not->toBeNull();
    });

    it('shows whether each provider was checked, never-checked ones included', function () {
        $this->actingAs($this->hq);
        $never = Integration::create(['channel' => 'maps', 'driver' => 'google_maps', 'name' => 'New', 'settings' => ['api_key' => 'k', 'map_type' => 'roadmap']]);
        $ok = Integration::create(['channel' => 'whatsapp', 'driver' => 'whatsapp_cloud', 'name' => 'Meta', 'settings' => whatsAppSettings()]);
        $ok->forceFill(['check_ok' => true])->save();
        $failed = Integration::create(['channel' => 'email', 'driver' => 'smtp', 'name' => 'Mail', 'settings' => ['host' => 'smtp.test']]);
        $failed->forceFill(['check_ok' => false])->save();

        Livewire::test(ListIntegrations::class)
            ->assertTableColumnStateSet('check_ok', 'never', $never)
            ->assertTableColumnStateSet('check_ok', 'ok', $ok)
            ->assertTableColumnStateSet('check_ok', 'failed', $failed);
    });

    it('reports a refused Maps key', function () {
        $this->actingAs($this->hq);
        Http::fake(['tile.googleapis.com/*' => Http::response(['error' => ['message' => 'API key not valid.']], 400)]);
        $integration = Integration::create(['channel' => 'maps', 'driver' => 'google_maps', 'name' => 'Google', 'settings' => ['api_key' => 'bad', 'map_type' => 'roadmap']]);

        Livewire::test(ListIntegrations::class)->callTableAction('check', $integration);

        $integration->refresh();
        expect($integration->check_ok)->toBeFalse()
            ->and($integration->check_message)->toContain('API key not valid.');
    });

    it('asks where to send the test e-mail and reports an unreachable server', function () {
        $this->actingAs($this->hq);
        $integration = Integration::create(['channel' => 'email', 'driver' => 'smtp', 'name' => 'Broken', 'settings' => [
            'host' => '127.0.0.1', 'port' => 1, 'encryption' => 'tls', 'from_address' => 'orders@sufra.qa',
        ]]);

        Livewire::test(ListIntegrations::class)->callTableAction('check', $integration, ['recipient' => 'hq@sufra.qa']);

        expect($integration->refresh()->check_ok)->toBeFalse();
    });

    it('speaks Arabic', function () {
        app()->setLocale('ar');
        $this->actingAs($this->hq);

        expect(IntegrationResource::getNavigationLabel())->toBe('التكاملات');
        Livewire::test(CreateIntegration::class)->assertOk()->assertSee('القناة')->assertDontSee('Channel');
    });
});
