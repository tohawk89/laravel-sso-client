<?php

namespace Tohawk89\SsoClient\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Tohawk89\SsoClient\Events\SsoUserLoggedOut;
use Tohawk89\SsoClient\Listeners\NotifySsoServerOfLogout;
use Tohawk89\SsoClient\Sso;
use Tohawk89\SsoClient\Support\LogoutMarker;
use Tohawk89\SsoClient\Support\RememberedSsoSession;
use Tohawk89\SsoClient\Support\SsoServer;
use Tohawk89\SsoClient\Support\SsoSession;

/**
 * Signs the user out here once they signed out of SSO anywhere else:
 * - instantly, if the server pushed a back-channel logout, or
 * - within `session_check_interval` seconds by asking the server (poll / auto mode).
 */
class EnsureSsoSessionIsValid
{
    public function __construct(private SsoServer $server) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->hasSession() || ! Auth::check()) {
            return $next($request);
        }

        $sso = new SsoSession($request->session());

        if (! $sso->active()) {
            // Signed in with a local password (allow_local_login): nothing to check.
            if (! Auth::viaRemember()) {
                return $next($request);
            }

            // Signed back in by the remember-me cookie: bring back this device's SSO sign-in.
            if (! RememberedSsoSession::restore($request, $sso, Auth::user())) {
                if (Sso::localLoginAllowed() && ! RememberedSsoSession::hasCookie($request)) {
                    return $next($request);
                }

                return $this->reauthenticate($request);
            }
        }

        $sub = (string) $sso->get('sub');

        if (LogoutMarker::loggedOutAfter($sub, (float) $sso->get('logged_in_at', 0))) {
            return $this->endSession($request, $sub, 'backchannel');
        }

        if (Sso::polls() && time() - (int) $sso->get('checked_at', 0) >= (int) config('sso.session_check_interval', 60)) {
            $result = $this->server->checkSession($sso);

            if ($result === SsoServer::ENDED) {
                return $this->endSession($request, $sub, 'session_check');
            }

            if ($result === SsoServer::UNREACHABLE) {
                Log::warning('SSO server unreachable during session check.');

                if (! config('sso.fail_open')) {
                    return $this->endSession($request, $sub, 'unreachable');
                }
            }

            $sso->put('checked_at', time());
            RememberedSsoSession::save($sso);
        }

        return $next($request);
    }

    /**
     * The SSO sign-in behind a remember-me login can't be found (e.g. the cache was cleared):
     * sign out on this device only and go through SSO again, silently if the SSO session is alive.
     */
    private function reauthenticate(Request $request): Response
    {
        Auth::guard(config('auth.defaults.guard'))->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        Cookie::queue(Cookie::forget(RememberedSsoSession::COOKIE));

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Please sign in again.'], 401);
        }

        return redirect()->guest(route('sso.login'));
    }

    private function endSession(Request $request, string $sub, string $reason): Response
    {
        // Already signed out at the server; don't call it back.
        NotifySsoServerOfLogout::skipNext();

        Auth::guard(config('auth.defaults.guard'))->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        SsoUserLoggedOut::dispatch($sub, $reason);

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Signed out by SSO.'], 401);
        }

        return redirect()->guest(route('login'));
    }
}
