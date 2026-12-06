<?php

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tohawk89\SsoClient\Events\SsoUserSynced;
use Tohawk89\SsoClient\Tests\Fixtures\User;

function fakeSsoServer(array $user = []): void
{
    Http::fake([
        'sso.example.com/oauth/token' => Http::response([
            'token_type' => 'Bearer', 'expires_in' => 3600,
            'access_token' => 'access-1', 'refresh_token' => 'refresh-1',
        ]),
        'sso.example.com/api/user' => Http::response(array_merge([
            'id' => 42, 'sub' => '42', 'name' => 'Aisyah', 'email' => 'aisyah@example.com', 'email_verified' => true,
        ], $user)),
    ]);
}

function callback(): \Illuminate\Testing\TestResponse
{
    return test()->withSession(['state' => 'abc', 'code_verifier' => 'verifier-123'])
        ->get('/sso/callback?code=auth-code&state=abc');
}

it('replaces /login with a redirect to the SSO server using PKCE', function () {
    $response = $this->get('/login');

    $response->assertRedirect();
    $url = $response->headers->get('Location');
    parse_str(parse_url($url, PHP_URL_QUERY), $q);

    expect($url)->toStartWith('https://sso.example.com/oauth/authorize?')
        ->and($q['client_id'])->toBe('client-123')
        ->and($q['redirect_uri'])->toBe('http://localhost/sso/callback')
        ->and($q['response_type'])->toBe('code')
        ->and($q['code_challenge_method'])->toBe('S256')
        ->and($q['state'])->not->toBeEmpty();
});

it('uses SSO_REDIRECT_URI when set (apps behind a proxy)', function () {
    config(['sso.redirect_uri' => 'https://client.example.com/sso/callback']);
    app()->forgetInstance(\Laravel\Socialite\Contracts\Factory::class);

    $location = $this->get('/sso/login')->headers->get('Location');
    parse_str(parse_url($location, PHP_URL_QUERY), $q);

    expect($q['redirect_uri'])->toBe('https://client.example.com/sso/callback');
});

it('blocks local registration in SSO-only mode', function () {
    $this->get('/register')->assertRedirect('/sso/login');
});

it('creates the user on first sign-in and logs them in', function () {
    Event::fake([SsoUserSynced::class]);
    fakeSsoServer();

    callback()->assertRedirect('/dashboard');

    $user = User::where('sso_id', '42')->sole();
    expect($user->email)->toBe('aisyah@example.com')
        ->and($user->name)->toBe('Aisyah')
        ->and($user->isSsoUser())->toBeTrue();
    $this->assertAuthenticatedAs($user);
    expect(session('sso.sub'))->toBe('42')->and(session('sso.access_token'))->toBe('access-1');

    Event::assertDispatched(SsoUserSynced::class, fn ($e) => $e->wasCreated);

    Http::assertSent(fn ($r) => $r->url() === 'https://sso.example.com/oauth/token'
        && $r['code_verifier'] === 'verifier-123'
        && $r['client_secret'] === 'secret-xyz');
});

it('links an existing local user by email and keeps their data', function () {
    $existing = User::create(['name' => 'Old Name', 'email' => 'aisyah@example.com', 'password' => 'x']);
    fakeSsoServer();

    callback()->assertRedirect('/dashboard');

    expect(User::count())->toBe(1);
    expect($existing->fresh()->sso_id)->toBe('42')->and($existing->fresh()->name)->toBe('Aisyah');
});

it('rejects unknown users when auto-create is off', function () {
    config(['sso.auto_create_users' => false]);
    fakeSsoServer();

    callback()->assertRedirect('/')->assertSessionHas('sso_error');
    $this->assertGuest();
});

it('restarts the login when the state does not match', function () {
    fakeSsoServer();

    $this->withSession(['state' => 'abc'])->get('/sso/callback?code=x&state=WRONG')->assertRedirect('/sso/login');
    $this->assertGuest();
});

it('handles a denied sign-in from the server', function () {
    $this->get('/sso/callback?error=access_denied')->assertRedirect('/')->assertSessionHas('sso_error');
});

it('does not link an existing local user when the SSO email is not verified', function () {
    $existing = User::create(['name' => 'Victim', 'email' => 'aisyah@example.com', 'password' => 'x']);
    fakeSsoServer(['email_verified' => false]);

    callback();

    expect($existing->fresh()->sso_id)->toBeNull();
    $this->assertGuest();
});
