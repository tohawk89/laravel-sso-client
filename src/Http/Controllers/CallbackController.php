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
use Tohawk89\SsoClient\Support\SsoSession;

class CallbackController
{
    public function __invoke(Request $request, SyncUser $sync): RedirectResponse
    {
        if ($request->filled('error')) {
            return $this->fail('Sign-in was cancelled or denied by the SSO server.');
        }

        try {
            $ssoUser = Socialite::driver('sso')->user();
        } catch (InvalidStateException) {
            // Expired or replayed callback (e.g. back button): just start again.
            return redirect()->route('sso.login');
        } catch (RequestException|ConnectionException $e) {
            Log::warning('SSO callback failed: '.$e->getMessage());

            return $this->fail('Could not complete sign-in with the SSO server. Please try again.');
        }

        try {
            $user = $sync($ssoUser);
        } catch (SsoUserNotAllowed) {
            return $this->fail('Your SSO account has no access to this application.');
        }

        Auth::login($user, (bool) config('sso.remember'));
        $request->session()->regenerate();
        (new SsoSession($request->session()))->start($ssoUser);

        return redirect()->intended(config('sso.redirect_after_login', '/'));
    }

    private function fail(string $message): RedirectResponse
    {
        return redirect(config('sso.redirect_after_logout', '/'))->with('sso_error', $message);
    }
}
