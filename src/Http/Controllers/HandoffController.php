<?php

namespace Tohawk89\SsoClient\Http\Controllers;

use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\Response;
use Tohawk89\SsoClient\TokenHandoff\TokenHandoff;

/**
 * GET /sso/handoff?redirect_uri=…&state=…[&code_challenge=…][&provider=google] – a SPA or mobile client
 * starts sign-in here and gets a one-time code back on its redirect_uri. `provider` asks
 * the SSO server to go straight to that social provider instead of its login page.
 */
class HandoffController
{
    public function __invoke(Request $request): Response
    {
        $redirectUri = (string) $request->query('redirect_uri', '');

        // Never redirect to a URI that isn't allowed: the code would be handed to whoever owns it.
        if (! TokenHandoff::redirectAllowed($redirectUri)) {
            return response('This redirect_uri is not allowed for SSO token handoff.', 400);
        }

        $state = (string) $request->query('state', '');
        $challenge = $request->query('code_challenge');
        $pending = ['redirect_uri' => $redirectUri, 'state' => $state];

        if ($state === '' || strlen($state) > 255) {
            return TokenHandoff::fail($pending, 'invalid_request', 'state is required (at most 255 characters).');
        }

        if (filled($challenge)) {
            if ($request->query('code_challenge_method', 'S256') !== 'S256' || ! preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', (string) $challenge)) {
                return TokenHandoff::fail($pending, 'invalid_request', 'code_challenge must be an S256 PKCE challenge.');
            }
        } elseif (config('sso.token_handoff.require_pkce')) {
            return TokenHandoff::fail($pending, 'invalid_request', 'code_challenge is required.');
        }

        $request->session()->put(TokenHandoff::SESSION, $pending + [
            'code_challenge' => filled($challenge) ? (string) $challenge : null,
            'started_at' => time(),
        ]);

        $provider = $request->query('provider');
        $driver = Socialite::driver('sso');

        // Only a hint: an SSO server that doesn't know or offer the provider shows its login page.
        if (is_string($provider) && preg_match('/^[a-z0-9_-]{1,32}$/', $provider)) {
            $driver->with(['provider' => $provider]);
        }

        return $driver->redirect();
    }
}
