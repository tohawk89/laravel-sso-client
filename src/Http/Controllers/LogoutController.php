<?php

namespace Tohawk89\SsoClient\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tohawk89\SsoClient\Sso;

class LogoutController
{
    /**
     * Sign out here, everywhere else (via the Logout listener), and of the SSO browser session.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        $wasSso = $request->session()->has(Sso::SESSION);

        Auth::guard(config('auth.defaults.guard'))->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $back = url(config('sso.redirect_after_logout', '/'));

        if ($wasSso && config('sso.logout_from_sso')) {
            return redirect()->away(Sso::url('sso/logout').'?'.http_build_query([
                'client_id' => config('sso.client_id'),
                'post_logout_redirect_uri' => $back,
            ]));
        }

        return redirect($back);
    }
}
