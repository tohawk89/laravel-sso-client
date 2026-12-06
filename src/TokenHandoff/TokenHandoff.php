<?php

namespace Tohawk89\SsoClient\TokenHandoff;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tohawk89\SsoClient\Sso;
use Tohawk89\SsoClient\Support\SsoSession;

/**
 * Token handoff for SPA and mobile clients that can't use this app's session cookie:
 * the client opens GET /sso/handoff, the user signs in with SSO, and the client gets
 * a one-time code back on its redirect_uri, which it swaps for an API token.
 */
class TokenHandoff
{
    /** Session key for a handoff waiting on the SSO callback. */
    public const SESSION = 'sso_handoff';

    /** Seconds a started handoff may wait for the SSO callback. */
    public const PENDING_TTL = 600;

    public static function enabled(): bool
    {
        return (bool) config('sso.token_handoff.enabled');
    }

    /**
     * Exact match against `allowed_redirects`; an entry ending in `*` matches by prefix.
     */
    public static function redirectAllowed(string $uri): bool
    {
        if ($uri === '' || str_contains($uri, '#') || blank(parse_url($uri, PHP_URL_SCHEME))) {
            return false;
        }

        foreach ((array) config('sso.token_handoff.allowed_redirects', []) as $allowed) {
            $allowed = trim((string) $allowed);

            if ($allowed === '' || $allowed === '*') {
                continue;
            }

            $matches = str_ends_with($allowed, '*')
                ? str_starts_with($uri, substr($allowed, 0, -1))
                : $uri === $allowed;

            if ($matches) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{redirect_uri: string, state: string, code_challenge: ?string, started_at: int}|null
     */
    public static function pullPending(Request $request): ?array
    {
        if (! $request->hasSession()) {
            return null;
        }

        $pending = $request->session()->pull(static::SESSION);

        if (! is_array($pending) || time() - (int) ($pending['started_at'] ?? 0) > static::PENDING_TTL) {
            return null;
        }

        return $pending;
    }

    /**
     * The user signed in with SSO: send the client a one-time code instead of starting a web session.
     *
     * @param  array{redirect_uri: string, state: string, code_challenge: ?string}  $pending
     */
    public static function complete(array $pending, Authenticatable $user, SocialiteUser $ssoUser): RedirectResponse
    {
        // The token gets its own SSO token pair, so refreshing it never breaks a web session.
        $store = TokenSsoState::store();
        (new SsoSession($store))->start($ssoUser);

        $code = HandoffCode::create([
            'user_id' => $user->getAuthIdentifier(),
            'code_challenge' => $pending['code_challenge'] ?? null,
            'sso' => $store->get(Sso::SESSION),
        ]);

        return static::redirectToClient($pending, ['code' => $code]);
    }

    /**
     * @param  array{redirect_uri: string, state: string}  $pending
     */
    public static function fail(array $pending, string $error, string $description): RedirectResponse
    {
        return static::redirectToClient($pending, ['error' => $error, 'error_description' => $description]);
    }

    /**
     * @param  array{redirect_uri: string, state: string}  $pending
     * @param  array<string, string>  $params
     */
    public static function redirectToClient(array $pending, array $params): RedirectResponse
    {
        $uri = $pending['redirect_uri'];
        $params['state'] = $pending['state'];

        // Fragment by default: it never reaches a server log or a Referer header.
        $separator = config('sso.token_handoff.response_mode', 'fragment') === 'query'
            ? (str_contains($uri, '?') ? '&' : '?')
            : '#';

        return redirect()->away($uri.$separator.http_build_query($params));
    }

    public static function pkceChallenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }
}
