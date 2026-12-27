<?php

use App\Domain\Identity\Enums\Role;
use App\Domain\Identity\Otp\OtpSender;
use App\Domain\Identity\Otp\WhatsAppOtpSender;
use App\Domain\Integrations\Integrations;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Integrations\SignInCodes;
use App\Filament\Resources\Integrations\Pages\EditIntegration;
use App\Filament\Resources\Integrations\Pages\ListIntegrations;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

/** Meta with the sign-in template in these states, one list per language check. */
function fakeMeta(array $statuses, array $created = [], array $message = ['messages' => [['id' => 'wamid.1']]], int $messageStatus = 200): void
{
    Http::preventStrayRequests();
    Http::fake([
        'graph.facebook.com/v23.0/2087654/message_templates*' => Http::response(['data' => array_map(
            fn (string $language, string $status) => ['name' => 'otp_code', 'language' => $language, 'status' => $status, 'category' => 'AUTHENTICATION'],
            array_keys($statuses), $statuses,
        )]),
        'graph.facebook.com/v23.0/2087654/upsert_message_templates' => Http::response(['data' => array_map(
            fn (string $language, string $status) => ['id' => '1', 'language' => $language, 'status' => $status],
            array_keys($created), $created,
        )]),
        'graph.facebook.com/v23.0/1098765/messages' => Http::response($message, $messageStatus),
    ]);
}

/** The code in the test message Meta was asked to send. */
function sentTestCode(): string
{
    $request = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/messages'))->last()[0];

    return $request['template']['components'][0]['parameters'][0]['text'];
}

/** The open window: Filament sends it apart from the page's own HTML. */
function shownWindow(Testable $page): string
{
    return (string) json_encode($page->effects['partials'] ?? []);
}

beforeEach(function () {
    config(['platform.otp.driver' => 'log', 'whatsapp.driver' => 'log']);
    $kit = OrderKit::build();
    Filament::setCurrentPanel('admin');
    $this->actingAs(User::factory()->staff(Role::HqAdmin, $kit->company->id)->create()->refresh());
    $this->integration = Integration::create(['channel' => 'whatsapp', 'driver' => 'whatsapp_cloud', 'name' => 'Meta', 'settings' => [
        'phone_number_id' => '1098765', 'business_account_id' => '2087654', 'access_token' => 'EAAG-secret-token', 'api_version' => 'v23.0',
    ]]);
    $this->press = fn (array $data = []): Testable => Livewire::test(ListIntegrations::class)->callTableAction('signInCodes', $this->integration, $data);
});

it('creates the message in both languages and waits for Meta', function () {
    fakeMeta([], created: ['ar' => 'PENDING', 'en' => 'PENDING']);

    ($this->press)(['phone' => '+97466000001']);

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/upsert_message_templates')
        && $r['name'] === 'otp_code'
        && $r['languages'] === ['ar', 'en']
        && $r['category'] === 'AUTHENTICATION'
        && $r['components'][1] === ['type' => 'FOOTER', 'code_expiration_minutes' => 5]
        && $r['components'][2]['buttons'] === [['type' => 'OTP', 'otp_type' => 'COPY_CODE']]);
    Http::assertNotSent(fn (Request $r) => str_ends_with($r->url(), '/messages'));
    expect(SignInCodes::on($this->integration->refresh()))->toBeFalse();
});

it('leaves an approved language alone when the other one is missing', function () {
    fakeMeta(['ar' => 'APPROVED'], created: ['en' => 'PENDING']);

    ($this->press)(['phone' => '+97466000001']);

    Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/upsert_message_templates') && $r['languages'] === ['en']);
});

it('does not send the message to Meta again while it is in review', function () {
    fakeMeta(['ar' => 'APPROVED', 'en' => 'PENDING']);

    ($this->press)(['phone' => '+97466000001']);

    Http::assertNotSent(fn (Request $r) => $r->method() === 'POST');
});

it('switches the codes to WhatsApp only once the code that arrived is typed in', function () {
    fakeMeta(['ar' => 'APPROVED', 'en' => 'APPROVED']);
    $integrations = app(Integrations::class);

    $page = Livewire::test(ListIntegrations::class)
        ->mountTableAction('signInCodes', $this->integration);
    expect(shownWindow($page))->toContain(__('integrations.sign_in.phone'))->not->toContain(__('integrations.sign_in.code'));

    $page->setTableActionData(['phone' => '+97466000001'])->callMountedTableAction();
    // The same window, now asking for the code.
    expect(shownWindow($page))->toContain(__('integrations.sign_in.code'));
    $code = sentTestCode();
    expect(SignInCodes::on($this->integration->refresh()))->toBeFalse();

    $page->setTableActionData(['phone' => '+97466000001', 'code' => $code === '111111' ? '222222' : '111111'])->callMountedTableAction();
    expect(SignInCodes::on($this->integration->refresh()))->toBeFalse();

    $page->setTableActionData(['phone' => '+97466000001', 'code' => $code])->callMountedTableAction()->assertHasNoTableActionErrors();
    expect(SignInCodes::on($this->integration->refresh()))->toBeTrue()
        ->and($this->integration->is_active)->toBeTrue();

    $integrations->apply();
    expect(config('platform.otp.driver'))->toBe('whatsapp')
        ->and(app(OtpSender::class))->toBeInstanceOf(WhatsAppOtpSender::class);

    // The same button takes them back.
    ($this->press)();
    $integrations->apply();
    expect(config('platform.otp.driver'))->toBe('log')
        ->and(config('whatsapp.driver'))->toBe('cloud');
});

it('sends a new test code when the code is left empty', function () {
    fakeMeta(['ar' => 'APPROVED', 'en' => 'APPROVED']);

    ($this->press)(['phone' => '+97466000001']);
    ($this->press)(['phone' => '+97466000001']);

    expect(Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/messages')))->toHaveCount(2)
        ->and(SignInCodes::on($this->integration->refresh()))->toBeFalse();
});

it('remembers the number while a code is waiting, so only the code is left to type', function () {
    fakeMeta(['ar' => 'APPROVED', 'en' => 'APPROVED']);
    ($this->press)(['phone' => '+97466000001']);

    Livewire::test(ListIntegrations::class)
        ->mountTableAction('signInCodes', $this->integration)
        ->assertTableActionDataSet(['phone' => '+97466000001'])
        ->setTableActionData(['code' => sentTestCode()])->callMountedTableAction();

    expect(SignInCodes::on($this->integration->refresh()))->toBeTrue();
});

it('says why Meta refused, and changes nothing', function () {
    fakeMeta(['ar' => 'APPROVED', 'en' => 'APPROVED'], message: ['error' => ['message' => 'Recipient phone number not in allowed list', 'code' => 131030]], messageStatus: 400);

    $step = app(SignInCodes::class)->prepare($this->integration, '+97466000001');

    expect($step->status)->toBe('danger')
        ->and($step->message)->toContain('Recipient phone number not in allowed list')
        ->and(SignInCodes::awaitingCode($this->integration))->toBeFalse();
});

it('never sends the test to a demo account, whose number may be somebody\'s', function () {
    fakeMeta(['ar' => 'APPROVED', 'en' => 'APPROVED']);

    expect(app(SignInCodes::class)->prepare($this->integration, '+97455000007')->status)->toBe('danger')
        ->and(app(SignInCodes::class)->prepare($this->integration, 'abc')->status)->toBe('danger');
    Http::assertNothingSent();
});

it('refuses a test code that has expired', function () {
    fakeMeta(['ar' => 'APPROVED', 'en' => 'APPROVED']);
    $codes = app(SignInCodes::class);
    $codes->prepare($this->integration, '+97466000001');
    $code = sentTestCode();

    $this->travel(11)->minutes();

    expect($codes->confirm($this->integration, $code)->status)->toBe('danger')
        ->and(SignInCodes::on($this->integration->refresh()))->toBeFalse();
});

it('keeps carrying the codes when the provider is edited', function () {
    $this->integration->update(['settings' => [...$this->integration->settings, SignInCodes::SETTING => true]]);

    Livewire::test(EditIntegration::class, ['record' => $this->integration->getRouteKey()])
        ->fillForm(['name' => 'Meta (live)'])->call('save')->assertHasNoFormErrors();

    expect($this->integration->refresh()->name)->toBe('Meta (live)')
        ->and(SignInCodes::on($this->integration))->toBeTrue();
});

it('is offered for WhatsApp only, in both languages', function (string $locale) {
    app()->setLocale($locale);
    $maps = Integration::create(['channel' => 'maps', 'driver' => 'google_maps', 'name' => 'G', 'settings' => ['api_key' => 'k', 'map_type' => 'roadmap']]);

    Livewire::test(ListIntegrations::class)
        ->assertTableActionVisible('signInCodes', $this->integration)
        ->assertTableActionHidden('signInCodes', $maps)
        ->assertSee(__('integrations.sign_in.action'));
})->with(['ar', 'en']);
