<?php

use Illuminate\Support\Facades\Http;
use Tohawk89\SsoClient\Tests\Fixtures\User;

function ssoSession(array $overrides = []): array
{
    return ['sso' => array_merge([
        'sub' => '42',
        'access_token' => 'access-1',
        'refresh_token' => 'refresh-1',
        'expires_at' => time() + 3600,
        'logged_in_at' => microtime(true) - 10,
        'checked_at' => time(),
    ], $overrides)];
}

function ssoUser(): User
{
    return User::create(['name' => 'Aisyah', 'email' => 'aisyah@example.com', 'password' => 'x', 'sso_id' => '42']);
}

beforeEach(fn () => Http::fake([
    'sso.example.com/.well-known/jwks.json' => Http::response(ssoKeys()['jwks']),
    'sso.example.com/api/logout' => Http::response(null, 204),
]));

it('signs out locally, tells the server, and ends the SSO browser session', function () {
    $user = ssoUser();

    $response = $this->actingAs($user)->withSession(ssoSession())->post('/logout');

    $this->assertGuest();
    $location = $response->headers->get('Location');
    parse_str(parse_url($location, PHP_URL_QUERY), $q);
    expect($location)->toStartWith('https://sso.example.com/sso/logout?')
        ->and($q['client_id'])->toBe('client-123')
        ->and($q['post_logout_redirect_uri'])->toBe('http://localhost');

    Http::assertSent(fn ($r) => $r->url() === 'https://sso.example.com/api/logout' && $r->hasHeader('Authorization', 'Bearer access-1'));
});

it('accepts a valid back-channel logout and signs the user out on the next request', function () {
    $user = ssoUser();

    $this->post('/sso/backchannel-logout', ['logout_token' => logoutToken()])->assertOk();

    $this->actingAs($user)->withSession(ssoSession())->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
});

it('does not sign out a user who logged in again after the back-channel logout', function () {
    $user = ssoUser();
    $this->post('/sso/backchannel-logout', ['logout_token' => logoutToken()])->assertOk();

    $this->actingAs($user)->withSession(ssoSession(['logged_in_at' => microtime(true) + 1]))
        ->get('/dashboard')->assertOk();
});

it('rejects forged, foreign and replayed logout tokens', function () {
    $this->post('/sso/backchannel-logout', ['logout_token' => 'not-a-jwt'])->assertStatus(400);
    $this->post('/sso/backchannel-logout', ['logout_token' => logoutToken(['aud' => 'other-client'])])->assertStatus(400);
    $this->post('/sso/backchannel-logout', ['logout_token' => logoutToken(['iss' => 'https://evil.example.com'])])->assertStatus(400);

    $token = logoutToken();
    $this->post('/sso/backchannel-logout', ['logout_token' => $token])->assertOk();
    $this->post('/sso/backchannel-logout', ['logout_token' => $token])->assertStatus(400);
});

it('signs the user out when the session check says the SSO session ended (poll mode)', function () {
    Http::fake([
        'sso.example.com/api/session/check' => Http::response(['message' => 'Unauthenticated.'], 401),
        'sso.example.com/oauth/token' => Http::response(['error' => 'invalid_grant'], 400),
    ]);

    $this->actingAs(ssoUser())->withSession(ssoSession(['checked_at' => 0]))
        ->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
});

it('keeps the user signed in while the SSO session is alive', function () {
    Http::fake(['sso.example.com/api/session/check' => Http::response(['active' => true])]);

    $this->actingAs(ssoUser())->withSession(ssoSession(['checked_at' => 0]))
        ->get('/dashboard')->assertOk();

    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/api/session/check'));
});

it('refreshes an expired access token before checking', function () {
    Http::fake([
        'sso.example.com/oauth/token' => Http::response(['access_token' => 'access-2', 'refresh_token' => 'refresh-2', 'expires_in' => 3600]),
        'sso.example.com/api/session/check' => Http::response(['active' => true]),
    ]);

    $this->actingAs(ssoUser())->withSession(ssoSession(['checked_at' => 0, 'expires_at' => time() - 5]))
        ->get('/dashboard')->assertOk();

    expect(session('sso.access_token'))->toBe('access-2');
});

it('stays signed in when the server is unreachable (fail open)', function () {
    Http::fake(['sso.example.com/*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('down')]);

    $this->actingAs(ssoUser())->withSession(ssoSession(['checked_at' => 0]))
        ->get('/dashboard')->assertOk();
});

it('does not touch users who signed in with a local password', function () {
    $local = User::create(['name' => 'Local', 'email' => 'local@example.com', 'password' => 'x']);

    $this->actingAs($local)->get('/dashboard')->assertOk();
    Http::assertNothingSent();
});
