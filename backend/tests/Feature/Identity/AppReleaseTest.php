<?php

use App\Domain\Branches\Phones\BranchPhones;

it('tells each staff app the version it should be on and where to get it', function (string $app) {
    config([
        "platform.{$app}_app.min_version" => '1.2.3',
        "platform.{$app}_app.download_url" => "https://example.test/v{version}/sufra-{$app}-{version}.apk",
    ]);

    $this->getJson("/api/v1/app-release?app={$app}")
        ->assertOk()
        ->assertHeader('Cache-Control', 'max-age=300, public')
        ->assertExactJson(['data' => [
            'version' => '1.2.3',
            'url' => "https://example.test/v1.2.3/sufra-{$app}-1.2.3.apk",
        ]]);
})->with(['restaurant', 'driver']);

it('comes with a real version and a secure download for both staff apps', function (string $app) {
    $release = $this->getJson("/api/v1/app-release?app={$app}")->assertOk()->json('data');

    expect($release['version'])->toMatch('/^\d+\.\d+\.\d+$/')
        ->and($release['url'])->toStartWith('https://')
        ->and($release['url'])->toEndWith("sufra-{$app}-{$release['version']}.apk");
})->with(['restaurant', 'driver']);

it('has nothing for the customer app, which is not a download', function () {
    $this->getJson('/api/v1/app-release?app=customer')->assertOk()->assertExactJson(['data' => null]);
});

it('has nothing while no version is asked for', function () {
    config(['platform.driver_app.min_version' => '']);

    $this->getJson('/api/v1/app-release?app=driver')->assertOk()->assertExactJson(['data' => null]);
});

it('refuses an app it does not know', function (string $query) {
    $this->getJson("/api/v1/app-release{$query}")->assertUnprocessable();
})->with(['', '?app=kitchen']);

it('asks phones for the same version the dashboard does', function () {
    $this->getJson('/api/v1/app-release?app=restaurant')
        ->assertJsonPath('data.version', BranchPhones::minVersion())
        ->assertJsonPath('data.url', BranchPhones::downloadUrl());
});
