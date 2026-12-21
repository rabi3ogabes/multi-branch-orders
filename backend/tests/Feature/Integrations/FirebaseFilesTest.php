<?php

use App\Domain\Identity\Enums\Role;
use App\Domain\Integrations\FirebaseFiles;
use App\Filament\Resources\Integrations\Pages\CreateIntegration;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\Support\OrderKit;

uses(RefreshDatabase::class);

function googleServicesJson(): string
{
    $client = fn (string $package, string $appId, string $key) => [
        'client_info' => ['mobilesdk_app_id' => $appId, 'android_client_info' => ['package_name' => $package]],
        'api_key' => [['current_key' => $key]],
    ];

    return json_encode([
        'project_info' => ['project_number' => '123456789012', 'project_id' => 'sufra-qa'],
        'client' => [
            $client('com.multibrand.customer', '1:123456789012:android:aaa111', 'AIza-android'),
            $client('com.multibrand.driver', '1:123456789012:android:ccc333', 'AIza-android'),
            $client('com.other.app', '1:123456789012:android:zzz999', 'AIza-other'),
        ],
    ], JSON_THROW_ON_ERROR);
}

const WEB_SNIPPET = <<<'JS'
// Import the functions you need from the SDKs you need
const firebaseConfig = {
  apiKey: "AIza-web",
  authDomain: "sufra-qa.firebaseapp.com",
  projectId: "sufra-qa",
  messagingSenderId: "123456789012",
  appId: "1:123456789012:web:bbb222"
};
JS;

it('reads google-services.json into our three Android apps by package name', function () {
    $read = FirebaseFiles::read(googleServicesJson());

    expect($read['kind'])->toBe(FirebaseFiles::ANDROID)
        ->and($read['values'])->toBe([
            'web_sender_id' => '123456789012',
            'android_app_customer' => '1:123456789012:android:aaa111',
            'android_api_key' => 'AIza-android',
            'android_app_driver' => '1:123456789012:android:ccc333',
        ]);
});

it('reads the web app config as Firebase shows it', function () {
    expect(FirebaseFiles::read(WEB_SNIPPET))->toBe(['kind' => FirebaseFiles::WEB, 'values' => [
        'web_app_id' => '1:123456789012:web:bbb222',
        'web_api_key' => 'AIza-web',
        'web_sender_id' => '123456789012',
    ]]);
});

it('knows the service account and the Apple file, and nothing else', function () {
    $account = json_encode(['type' => 'service_account', 'project_id' => 'sufra-qa', 'client_email' => 'a@sufra-qa.iam.gserviceaccount.com', 'private_key' => '-----BEGIN PRIVATE KEY-----']);

    expect(FirebaseFiles::read((string) $account))->toBe(['kind' => FirebaseFiles::SERVICE_ACCOUNT, 'values' => ['service_account' => $account]])
        ->and(FirebaseFiles::read('<?xml version="1.0"?><plist><dict><key>GOOGLE_APP_ID</key><string>1:1:ios:1</string></dict></plist>'))->toBe(['kind' => FirebaseFiles::APPLE, 'values' => []])
        ->and(FirebaseFiles::read('{"hello":"world"}'))->toBe(['kind' => null, 'values' => []]);
});

it('fills the Push provider form from dropped Firebase files', function () {
    Filament::setCurrentPanel('admin');
    $kit = OrderKit::build();
    $this->actingAs(User::factory()->staff(Role::HqAdmin, $kit->company->id)->create());

    Livewire::test(CreateIntegration::class)
        ->fillForm(['channel' => 'push'])
        ->fillForm(['settings.firebase_files' => [
            UploadedFile::fake()->createWithContent('google-services.json', googleServicesJson()),
            UploadedFile::fake()->createWithContent('firebase-config.js', WEB_SNIPPET),
        ]])
        ->assertFormSet([
            'settings.android_app_customer' => '1:123456789012:android:aaa111',
            'settings.android_app_driver' => '1:123456789012:android:ccc333',
            'settings.android_api_key' => 'AIza-android',
            'settings.web_app_id' => '1:123456789012:web:bbb222',
            'settings.web_api_key' => 'AIza-web',
            'settings.web_sender_id' => '123456789012',
        ])
        ->assertNotified(__('integrations.upload.done'));
});
