<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tohawk89\SsoClient\Support\RememberedSsoSession;

beforeEach(function () {
    config(['sso.remember' => true]);

    Http::fake([
        'sso.example.com/oauth/token' => Http::response([
            'token_type' => 'Bearer', 'expires_in' => 3600,
            'access_token' => 'access-1', 'refresh_token' => 'refresh-1',
        ]),
        'sso.example.com/api/user' => Http::response([
            'id' => 42, 'sub' => '42', 'name' => 'Aisyah', 'email' => 'aisyah@example.com', 'email_verified' => true,
        ]),
        'sso.example.com/.well-known/jwks.json' => Http::response(ssoKeys()['jwks']),
    ]);
});

/**
 * Sign in with SSO, then come back after the session expired with only the cookies.
 * $between runs while the user is away.
 */
function returnAfterSessionExpired(?Closure $between = null): TestResponse
{
    $signIn = test()->withSession(['state' => 'abc', 'code_verifier' => 'verifier-123'])
        ->get('/sso/callback?code=auth-code&state=abc');

    $recaller = Auth::guard()->getRecallerName();
    $cookies = [
        $recaller => $signIn->getCookie($recaller)->getValue(),
        RememberedSsoSession::COOKIE => $signIn->getCookie(RememberedSsoSession::COOKIE)->getValue(),
    ];

    test()->flushSession();
    app('auth')->forgetGuards();

    if ($between) {
        $between();
    }

    return test()->withCookies($cookies)->get('/dashboard');
}

it('restores the SSO sign-in when remember-me signs the user back in', function () {
    returnAfterSessionExpired()->assertOk();

    $this->assertAuthenticated();
    expect(session('sso.sub'))->toBe('42')->and(session('sso.access_token'))->toBe('access-1');
});

it('still signs a remembered user out after a back-channel logout', function () {
    returnAfterSessionExpired(fn () => test()->post('/sso/backchannel-logout', ['logout_token' => logoutToken()])->assertOk())
        ->assertRedirect('/login');

    $this->assertGuest();
});

it('sends a remembered user through SSO again when their SSO sign-in is gone', function () {
    // e.g. php artisan cache:clear while the user was away
    returnAfterSessionExpired(fn () => Cache::flush())->assertRedirect('/sso/login');

    $this->assertGuest();
});
