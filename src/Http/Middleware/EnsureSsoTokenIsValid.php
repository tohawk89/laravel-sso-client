<?php

namespace Tohawk89\SsoClient\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Tohawk89\SsoClient\Contracts\IssuesApiTokens;
use Tohawk89\SsoClient\Events\SsoUserLoggedOut;
use Tohawk89\SsoClient\Sso;
use Tohawk89\SsoClient\Support\LogoutMarker;
use Tohawk89\SsoClient\Support\SsoServer;
use Tohawk89\SsoClient\Support\SsoSession;
use Tohawk89\SsoClient\TokenHandoff\TokenSsoState;

/**
 * `sso.token` – the API-token version of EnsureSsoSessionIsValid. Put it after your
 * token auth middleware (e.g. ['auth:sanctum', 'sso.token']). Tokens that didn't come
 * from the SSO token handoff pass through untouched. A handoff token whose SSO record is
 * gone (e.g. the cache was cleared) is signed out, since its SSO sign-in can't be checked.
 */
class EnsureSsoTokenIsValid
{
    public function __construct(private IssuesApiTokens $tokens, private SsoServer $server) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tokenId = $request->user() ? $this->tokens->currentTokenId($request) : null;

        if ($tokenId === null) {
            return $next($request);
        }

        $state = TokenSsoState::get($tokenId);

        if (! $state) {
            return $this->signOut($request, $tokenId);
        }

        $sub = (string) $state['sub'];

        if (LogoutMarker::loggedOutAfter($sub, (float) ($state['logged_in_at'] ?? 0))) {
            return $this->signOut($request, $tokenId);
        }

        if (Sso::polls() && $this->checkIsDue($state)) {
            $result = $this->check($tokenId);

            if ($result === SsoServer::ENDED) {
                SsoUserLoggedOut::dispatch($sub, 'session_check');

                return $this->signOut($request, $tokenId);
            }

            if ($result === SsoServer::UNREACHABLE) {
                Log::warning('SSO server unreachable during token check.');

                if (! config('sso.fail_open')) {
                    return $this->signOut($request, $tokenId);
                }
            }
        }

        return $next($request);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function checkIsDue(array $state): bool
    {
        return time() - (int) ($state['checked_at'] ?? 0) >= (int) config('sso.session_check_interval', 60);
    }

    /**
     * Ask the SSO server whether the sign-in behind this token is still alive.
     * Another request already checking means it's alive as far as this one is concerned.
     */
    private function check(string $tokenId): string
    {
        $lock = TokenSsoState::lock($tokenId);

        if (! $lock->get()) {
            return SsoServer::ALIVE;
        }

        try {
            // Re-read inside the lock: a parallel request may have just checked and rotated the tokens.
            $state = TokenSsoState::get($tokenId);

            if (! $state || ! $this->checkIsDue($state)) {
                return SsoServer::ALIVE;
            }

            $store = TokenSsoState::store($state);
            $result = $this->server->checkSession(new SsoSession($store));

            if ($result !== SsoServer::ENDED) {
                TokenSsoState::put($tokenId, array_merge($store->get(Sso::SESSION), ['checked_at' => time()]));
            }

            return $result;
        } finally {
            $lock->release();
        }
    }

    private function signOut(Request $request, string $tokenId): Response
    {
        $this->tokens->revoke($request->user(), $tokenId);
        TokenSsoState::forget($tokenId);

        return response()->json(['message' => 'Signed out by SSO.'], 401);
    }
}
