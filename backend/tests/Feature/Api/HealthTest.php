<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

it('reports a healthy server', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database', 'ok')
        ->assertJsonPath('checks.cache', 'ok')
        ->assertJsonStructure(['status', 'version', 'checks', 'ops', 'time']);
});

it('returns 503 when the database is down', function () {
    DB::shouldReceive('select')->andThrow(new RuntimeException('connection refused'));

    $this->getJson('/api/v1/health')
        ->assertStatus(503)
        ->assertJsonPath('status', 'down')
        ->assertJsonPath('checks.database', 'fail');
});

it('answers in the language the app asks for', function () {
    $this->getJson('/api/v1/health', ['Accept-Language' => 'ar'])
        ->assertHeader('Content-Language', 'ar');

    $this->getJson('/api/v1/health', ['Accept-Language' => 'fr'])
        ->assertHeader('Content-Language', 'en');
});

it('renders unknown API routes as JSON', function () {
    $this->get('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});

it('matches regional variants to the base language', function () {
    $this->getJson('/api/v1/health', ['Accept-Language' => 'ar-SA,ar;q=0.9,en;q=0.8'])
        ->assertHeader('Content-Language', 'ar');
});
