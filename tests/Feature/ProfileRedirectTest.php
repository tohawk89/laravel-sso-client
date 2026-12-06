<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => config(['sso.profile_redirect' => true]));

function fakeClientConfig(array $profile, int $status = 200): void
{
    Http::fake([
        'sso.example.com/api/client/config' => Http::response(['profile' => $profile], $status),
    ]);
}

it('sends /profile to the SSO profile page with a way back', function () {
    fakeClientConfig(['enabled' => true, 'paths' => ['profile'], 'url' => 'https://sso.example.com/profile?client_id=client-123']);

    $this->get('/profile', ['Referer' => 'http://localhost/dashboard?tab=2'])
        ->assertRedirect('https://sso.example.com/profile?client_id=client-123&return_to='.urlencode('http://localhost/dashboard?tab=2'));
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Basic '.base64_encode('client-123:secret-xyz')));
});

it('sends people back to the home page rather than looping or leaving the app', function () {
    fakeClientConfig(['enabled' => true, 'paths' => ['profile'], 'url' => 'https://sso.example.com/profile?client_id=client-123']);
    $home = 'https://sso.example.com/profile?client_id=client-123&return_to='.urlencode('http://localhost');

    $this->get('/profile')->assertRedirect($home);
    $this->get('/profile', ['Referer' => 'http://localhost/profile'])->assertRedirect($home);
    $this->get('/profile', ['Referer' => 'https://elsewhere.example.com/page'])->assertRedirect($home);
});

it('leaves wire:navigate with a page load instead of a cross-origin redirect', function () {
    fakeClientConfig(['enabled' => true, 'paths' => ['profile'], 'url' => 'https://sso.example.com/profile?client_id=client-123']);
    $target = 'https://sso.example.com/profile?client_id=client-123&return_to='.urlencode('http://localhost');

    $this->get('/profile', ['X-Livewire-Navigate' => '1'])
        ->assertOk()
        ->assertSee('window.location.replace('.json_encode($target, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES).')', false)
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('supports wildcard paths and leaves other pages alone', function () {
    fakeClientConfig(['enabled' => true, 'paths' => ['account/*'], 'url' => 'https://sso.example.com/profile?client_id=client-123']);

    $this->get('/account/settings')->assertRedirect();
    $this->get('/dashboard')->assertRedirect('/login');
    $this->get('/')->assertOk()->assertSee('home');
});

it('does nothing when the server has it switched off', function () {
    fakeClientConfig(['enabled' => false, 'paths' => ['profile'], 'url' => 'https://sso.example.com/profile']);

    $this->get('/profile')->assertNotFound();
});

it('fails open when the server cannot be reached', function () {
    fakeClientConfig([], 500);

    $this->get('/profile')->assertNotFound();
});

it('ignores non-GET requests and JSON calls', function () {
    fakeClientConfig(['enabled' => true, 'paths' => ['profile'], 'url' => 'https://sso.example.com/profile']);

    $this->getJson('/profile')->assertNotFound();
    $this->post('/profile')->assertNotFound();
});

it('never redirects to a host other than the SSO server', function () {
    fakeClientConfig(['enabled' => true, 'paths' => ['profile'], 'url' => 'https://evil.example.com/profile']);

    $this->get('/profile')->assertNotFound();
});

it('caches the settings and lets the host app opt out', function () {
    fakeClientConfig(['enabled' => true, 'paths' => ['profile'], 'url' => 'https://sso.example.com/profile']);

    $this->get('/profile')->assertRedirect();
    $this->get('/profile')->assertRedirect();
    Http::assertSentCount(1);

    config(['sso.profile_redirect' => false]);
    $this->get('/profile')->assertNotFound();
});

it('refreshes the settings with sso:refresh', function () {
    Cache::put('sso:config:'.md5('https://sso.example.com|client-123'), ['profile' => ['enabled' => false]], 600);
    fakeClientConfig(['enabled' => true, 'paths' => ['profile'], 'url' => 'https://sso.example.com/profile']);

    $this->artisan('sso:refresh')->expectsOutputToContain('Settings refreshed')->assertSuccessful();

    $this->get('/profile')->assertRedirect();
});
