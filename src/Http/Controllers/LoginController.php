<?php

namespace Tohawk89\SsoClient\Http\Controllers;

use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse;

class LoginController
{
    /**
     * Send the user to the SSO server (state + PKCE handled by Socialite).
     */
    public function __invoke(Request $request): RedirectResponse
    {
        if ($request->user()) {
            return redirect()->intended(config('sso.redirect_after_login', '/'));
        }

        return Socialite::driver('sso')->redirect();
    }
}
