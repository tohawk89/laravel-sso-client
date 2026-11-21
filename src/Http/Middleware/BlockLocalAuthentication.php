<?php

namespace Tohawk89\SsoClient\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SSO-only mode: registration, password reset and similar local-auth routes
 * from Breeze / Fortify / Jetstream / starter kits send users to SSO instead.
 */
class BlockLocalAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        $name = $request->route()?->getName();

        if ($name && in_array($name, (array) config('sso.blocked_routes', []), true)) {
            return redirect()->route('sso.login');
        }

        return $next($request);
    }
}
