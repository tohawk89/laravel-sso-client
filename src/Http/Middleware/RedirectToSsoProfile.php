<?php

namespace Tohawk89\SsoClient\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tohawk89\SsoClient\Sso;
use Tohawk89\SsoClient\Support\ServerConfig;

/**
 * When the SSO server says this app uses the SSO profile page, browser visits to the
 * listed paths (e.g. /profile) go to the SSO profile, with a link back here.
 *
 * Runs as global middleware, so it works even if the app has no /profile route.
 */
class RedirectToSsoProfile
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('sso.profile_redirect', true)
            || (! $request->isMethod('GET') && ! $request->isMethod('HEAD'))
            || $request->expectsJson()
            || $request->is(trim((string) config('sso.callback_path', 'sso/callback'), '/'), 'sso/*')) {
            return $next($request);
        }

        $profile = ServerConfig::profile();

        if (! $profile['enabled'] || $profile['paths'] === [] || ! $this->isSsoUrl($profile['url'])) {
            return $next($request);
        }

        if (! $request->is(...$profile['paths'])) {
            return $next($request);
        }

        $separator = str_contains($profile['url'], '?') ? '&' : '?';
        $target = $profile['url'].$separator.http_build_query(['return_to' => $this->returnTo($request, $profile['paths'])]);

        if ($request->hasHeader('X-Livewire-Navigate')) {
            return $this->leaveLivewireNavigation($target);
        }

        return redirect()->away($target);
    }

    /**
     * wire:navigate loads pages with fetch(), and the browser blocks a fetch that is
     * redirected to another origin, so Livewire would silently do nothing. Answer with a
     * small same-origin page instead; Livewire swaps it in and runs its script, which
     * leaves for the SSO profile with a normal page load.
     */
    private function leaveLivewireNavigation(string $target): Response
    {
        $url = e($target);
        $json = json_encode($target, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES);

        return response(<<<HTML
            <!DOCTYPE html>
            <html><head><meta charset="utf-8"><meta http-equiv="refresh" content="0;url={$url}"><title>Redirecting…</title></head>
            <body><a href="{$url}">Continue to your profile</a><script>window.location.replace({$json});</script></body></html>
            HTML)->header('Cache-Control', 'no-store');
    }

    /**
     * Where "Back to this app" should go: the page the user came from, if it is on this
     * app and isn't itself a profile path (that would loop); otherwise the home page.
     *
     * @param  list<string>  $paths
     */
    private function returnTo(Request $request, array $paths): string
    {
        $referer = (string) $request->headers->get('referer', '');
        $home = url('/');

        if ($referer === '' || parse_url($referer, PHP_URL_HOST) !== $request->getHost()) {
            return $home;
        }

        $path = trim((string) parse_url($referer, PHP_URL_PATH), '/');

        foreach ($paths as $pattern) {
            if (\Illuminate\Support\Str::is(trim($pattern, '/'), $path)) {
                return $home;
            }
        }

        return $referer;
    }

    /**
     * Only ever send people to the configured SSO server.
     */
    private function isSsoUrl(?string $url): bool
    {
        if ($url === null) {
            return false;
        }

        $origin = fn (string $u) => strtolower((string) parse_url($u, PHP_URL_SCHEME)).'://'.strtolower((string) parse_url($u, PHP_URL_HOST)).(parse_url($u, PHP_URL_PORT) ? ':'.parse_url($u, PHP_URL_PORT) : '');

        return $origin($url) === $origin(Sso::issuer());
    }
}
