<?php

namespace Nazar\SsoClient\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Nazar\SsoClient\Events\SsoUserLoggedOut;
use Nazar\SsoClient\Listeners\NotifySsoServerOfLogout;
use Nazar\SsoClient\Sso;
use Nazar\SsoClient\Support\LogoutMarker;
use Nazar\SsoClient\Support\SsoServer;
use Nazar\SsoClient\Support\SsoSession;
use Symfony\Component\HttpFoundation\Response;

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

        // Signed in with a local password (allow_local_login): nothing to check.
        if (! $sso->active()) {
            return $next($request);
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
        }

        return $next($request);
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
