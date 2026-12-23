<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tohawk89\SsoClient\Contracts\IssuesApiTokens;
use Tohawk89\SsoClient\TokenHandoff\TokenHandoff;
use Tohawk89\SsoClient\TokenHandoff\TokenSsoState;

/**
 * @param  array<string, mixed>  $stubs  checked before the default sign-in stubs
 */
function fakeHandoffSsoServer(array $stubs = []): void
{
    Http::fake($stubs + [
        'sso.example.com/oauth/token' => Http::response([
            'token_type' => 'Bearer', 'expires_in' => 3600,
            'access_token' => 'access-1', 'refresh_token' => 'refresh-1',
        ]),
        'sso.example.com/api/user' => Http::response([
            'id' => 42, 'sub' => '42', 'name' => 'Aisyah', 'email' => 'aisyah@example.com', 'email_verified' => true,
        ]),
        'sso.example.com/.well-known/jwks.json' => Http::response(ssoKeys()['jwks']),
        'sso.example.com/api/logout' => Http::response(null, 204),
    ]);
}

/**
 * The SSO server sends the browser back after a handoff was started.
 *
 * @param  array<string, mixed>  $pending
 */
function handoffCallback(array $pending = [], string $query = 'code=auth-code&state=abc'): TestResponse
{
    return test()->withSession([
        'state' => 'abc',
        'code_verifier' => 'verifier-123',
        TokenHandoff::SESSION => array_merge([
            'redirect_uri' => 'https://game.example.com/',
            'state' => 'client-state',
            'code_challenge' => null,
            'started_at' => time(),
        ], $pending),
    ])->get('/sso/callback?'.$query);
}

/**
 * @return array<string, string>
 */
function clientParams(TestResponse $response): array
{
    $location = (string) $response->headers->get('Location');
    parse_str((string) (parse_url($location, PHP_URL_FRAGMENT) ?? parse_url($location, PHP_URL_QUERY)), $params);

    return $params;
}

function handoffToken(): string
{
    $code = clientParams(handoffCallback())['code'];

    return test()->postJson('/sso/handoff/token', ['code' => $code])->json('access_token');
}

/**
 * Make the token's next request check with the SSO server.
 */
function makeTokenCheckDue(string $token): void
{
    $tokenId = app(IssuesApiTokens::class)->tokens[$token]['id'];

    TokenSsoState::put($tokenId, array_merge(TokenSsoState::get($tokenId), ['checked_at' => time() - 61]));
}

beforeEach(fn () => fakeHandoffSsoServer());

it('starts SSO sign-in for an allowed redirect_uri', function () {
    $response = $this->get('/sso/handoff?'.http_build_query(['redirect_uri' => 'http://localhost:5173/play', 'state' => 'client-state']));

    expect($response->headers->get('Location'))->toStartWith('https://sso.example.com/oauth/authorize?');
    expect(session(TokenHandoff::SESSION))->toMatchArray(['redirect_uri' => 'http://localhost:5173/play', 'state' => 'client-state']);
});

it('passes a social provider on to the SSO server', function () {
    $location = $this->get('/sso/handoff?'.http_build_query([
        'redirect_uri' => 'https://game.example.com/', 'state' => 'client-state', 'provider' => 'google',
    ]))->headers->get('Location');

    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
    expect($query)->toMatchArray(['provider' => 'google', 'code_challenge_method' => 'S256']);
});

it('leaves out a provider that is missing or malformed', function (mixed $provider) {
    $location = $this->get('/sso/handoff?'.http_build_query([
        'redirect_uri' => 'https://game.example.com/', 'state' => 'client-state', 'provider' => $provider,
    ]))->headers->get('Location');

    expect($location)->toStartWith('https://sso.example.com/oauth/authorize?')->not->toContain('provider');
})->with(['missing' => null, 'malformed' => 'google&client_id=x', 'array' => [['google']]]);

it('refuses redirect URIs that are not allowed, without redirecting', function (string $uri) {
    $this->get('/sso/handoff?'.http_build_query(['redirect_uri' => $uri, 'state' => 'client-state']))
        ->assertStatus(400);

    expect(session(TokenHandoff::SESSION))->toBeNull();
})->with([
    'unknown host' => 'https://evil.example.com/',
    'lookalike of an exact entry' => 'https://game.example.com/?next=https://evil.example.com',
    'fragment' => 'https://game.example.com/#x',
    'missing' => '',
]);

it('sends the client an error when state is missing', function () {
    $response = $this->get('/sso/handoff?'.http_build_query(['redirect_uri' => 'https://game.example.com/']));

    expect($response->headers->get('Location'))->toStartWith('https://game.example.com/#')
        ->and(clientParams($response)['error'])->toBe('invalid_request');
});

it('requires a PKCE challenge when require_pkce is on', function () {
    config(['sso.token_handoff.require_pkce' => true]);

    $response = $this->get('/sso/handoff?'.http_build_query(['redirect_uri' => 'https://game.example.com/', 'state' => 'client-state']));

    expect(clientParams($response)['error'])->toBe('invalid_request');
});

it('hands the client a one-time code instead of starting a web session', function () {
    $response = handoffCallback();

    $params = clientParams($response);
    expect($response->headers->get('Location'))->toStartWith('https://game.example.com/#code=')
        ->and($params['state'])->toBe('client-state')
        ->and($params['code'])->toHaveLength(64);
    $this->assertGuest();
});

it('swaps the code for an API token once', function () {
    $code = clientParams(handoffCallback())['code'];

    $response = $this->postJson('/sso/handoff/token', ['code' => $code]);

    $response->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJson(['token_type' => 'Bearer', 'user' => ['email' => 'aisyah@example.com']]);
    $this->withToken($response->json('access_token'))->getJson('/api/me')
        ->assertOk()->assertJson(['email' => 'aisyah@example.com']);

    $this->postJson('/sso/handoff/token', ['code' => $code])
        ->assertStatus(400)->assertJson(['error' => 'invalid_grant']);
});

it('rejects an expired code', function () {
    $code = clientParams(handoffCallback())['code'];

    $this->travel(61)->seconds();

    $this->postJson('/sso/handoff/token', ['code' => $code])->assertStatus(400);
});

it('checks the PKCE verifier', function () {
    $verifier = str_repeat('v', 50);
    $pending = ['code_challenge' => TokenHandoff::pkceChallenge($verifier)];

    $code = clientParams(handoffCallback($pending))['code'];
    $this->postJson('/sso/handoff/token', ['code' => $code, 'code_verifier' => 'wrong'])->assertStatus(400);

    $code = clientParams(handoffCallback($pending))['code'];
    $this->postJson('/sso/handoff/token', ['code' => $code, 'code_verifier' => $verifier])->assertOk();
});

it('sends the client an error when sign-in was denied', function () {
    $response = handoffCallback(query: 'error=access_denied&state=abc');

    expect(clientParams($response))->toMatchArray(['error' => 'access_denied', 'state' => 'client-state']);
});

it('revokes handoff tokens on back-channel logout', function () {
    $token = handoffToken();

    $this->post('/sso/backchannel-logout', ['logout_token' => logoutToken()])->assertOk();

    $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
});

it('revokes the token when the SSO session has ended (poll)', function () {
    $token = handoffToken();
    fakeHandoffSsoServer(['sso.example.com/api/session/check' => Http::response(null, 401)]);

    makeTokenCheckDue($token);

    $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    expect(app(IssuesApiTokens::class)->tokens)->toBeEmpty();
});

it('keeps the token while the SSO session is alive, using its own SSO tokens', function () {
    $token = handoffToken();
    fakeHandoffSsoServer(['sso.example.com/api/session/check' => Http::response(['active' => true])]);

    makeTokenCheckDue($token);

    $this->withToken($token)->getJson('/api/me')->assertOk();
    Http::assertSent(fn ($request) => $request->url() === 'https://sso.example.com/api/session/check'
        && $request->hasHeader('Authorization', 'Bearer access-1'));
});

it('signs a handoff token out when its SSO record is gone', function () {
    $token = handoffToken();

    // e.g. php artisan cache:clear: the token's SSO sign-in can no longer be checked.
    TokenSsoState::forget(app(IssuesApiTokens::class)->tokens[$token]['id']);

    $this->withToken($token)->getJson('/api/me')->assertUnauthorized();
    expect(app(IssuesApiTokens::class)->tokens)->toBeEmpty();
});

it('signs out with DELETE: revokes the token and tells the SSO server', function () {
    $token = handoffToken();

    $this->withToken($token)->deleteJson('/sso/handoff/token')->assertNoContent();

    expect(app(IssuesApiTokens::class)->tokens)->toBeEmpty();
    Http::assertSent(fn ($request) => $request->url() === 'https://sso.example.com/api/logout'
        && $request->hasHeader('Authorization', 'Bearer access-1'));
});

it('does not let an abandoned handoff take over a normal web sign-in', function () {
    $this->withSession([TokenHandoff::SESSION => ['redirect_uri' => 'https://game.example.com/', 'state' => 'x', 'started_at' => time()]])
        ->get('/sso/login');

    expect(session(TokenHandoff::SESSION))->toBeNull();
});
