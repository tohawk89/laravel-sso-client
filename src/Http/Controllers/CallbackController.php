<?php

namespace Tohawk89\SsoClient\Http\Controllers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Tohawk89\SsoClient\Actions\SyncUser;
use Tohawk89\SsoClient\Exceptions\SsoUserNotAllowed;
use Tohawk89\SsoClient\Support\RememberedSsoSession;
use Tohawk89\SsoClient\Support\SsoSession;
use Tohawk89\SsoClient\TokenHandoff\TokenHandoff;

class CallbackController
{
    public function __invoke(Request $request, SyncUser $sync): RedirectResponse
    {
        // Started by a SPA or mobile client: it gets a one-time code instead of a web session.
        $handoff = TokenHandoff::enabled() ? TokenHandoff::pullPending($request) : null;

        if ($request->filled('error')) {
            return $handoff
                ? TokenHandoff::fail($handoff, 'access_denied', 'Sign-in was cancelled or denied by the SSO server.')
                : $this->fail('Sign-in was cancelled or denied by the SSO server.');
        }

        try {
            $ssoUser = Socialite::driver('sso')->user();
        } catch (InvalidStateException) {
            // Expired or replayed callback (e.g. back button): just start again.
            return $handoff
                ? TokenHandoff::fail($handoff, 'invalid_request', 'Sign-in expired. Please try again.')
                : redirect()->route('sso.login');
        } catch (RequestException|ConnectionException $e) {
            Log::warning('SSO callback failed: '.$e->getMessage());

            return $handoff
                ? TokenHandoff::fail($handoff, 'server_error', 'Could not complete sign-in with the SSO server.')
                : $this->fail('Could not complete sign-in with the SSO server. Please try again.');
        }

        try {
            $user = $sync($ssoUser);
        } catch (SsoUserNotAllowed) {
            return $handoff
                ? TokenHandoff::fail($handoff, 'access_denied', 'Your SSO account has no access to this application.')
                : $this->fail('Your SSO account has no access to this application.');
        }

        if ($handoff) {
            return TokenHandoff::complete($handoff, $user, $ssoUser);
        }

        Auth::login($user, (bool) config('sso.remember'));
        $request->session()->regenerate();
        $sso = new SsoSession($request->session());
        $sso->start($ssoUser);

        if (config('sso.remember')) {
            RememberedSsoSession::start($sso);
        }

        return redirect()->intended(config('sso.redirect_after_login', '/'));
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect(config('sso.redirect_after_logout', '/'))->with('sso_error', $message);
    }
}
