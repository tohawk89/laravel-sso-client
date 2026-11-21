<?php

namespace Tohawk89\SsoClient\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Tohawk89\SsoClient\Sso;

/**
 * Server-to-server calls to the SSO server.
 */
class SsoServer
{
    public const ALIVE = 'alive';

    public const ENDED = 'ended';

    public const UNREACHABLE = 'unreachable';

    /**
     * Is the user's SSO session still alive? Refreshes the access token when needed.
     */
    public function checkSession(SsoSession $session): string
    {
        try {
            if ($session->tokenExpiresSoon() && ! $this->refresh($session)) {
                return self::ENDED;
            }

            $response = $this->http()->withToken((string) $session->get('access_token'))->get(Sso::url('api/session/check'));

            if ($response->status() === 401 && $this->refresh($session)) {
                $response = $this->http()->withToken((string) $session->get('access_token'))->get(Sso::url('api/session/check'));
            }

            if ($response->successful()) {
                return self::ALIVE;
            }

            return in_array($response->status(), [401, 403], true) ? self::ENDED : self::UNREACHABLE;
        } catch (ConnectionException) {
            return self::UNREACHABLE;
        }
    }

    /**
     * Swap the refresh token for a new access token. False = the SSO session is over.
     *
     * @throws ConnectionException when the server can't be reached
     */
    public function refresh(SsoSession $session): bool
    {
        $refresh = $session->get('refresh_token');

        if (blank($refresh)) {
            return false;
        }

        try {
            $token = Socialite::driver('sso')->refreshToken($refresh);
        } catch (RequestException $e) {
            if ($e->response->status() >= 500) {
                throw new ConnectionException('SSO server error: '.$e->response->status());
            }

            return false;
        }

        $session->updateTokens($token->token, $token->refreshToken, $token->expiresIn ? (int) $token->expiresIn : null);

        return true;
    }

    /**
     * Tell the SSO server the user signed out, so it signs them out everywhere.
     * Never throws: logout must always succeed locally.
     */
    public function logout(SsoSession $session): void
    {
        $token = $session->get('access_token');

        if (blank($token)) {
            return;
        }

        try {
            $response = $this->http()->withToken($token)->post(Sso::url('api/logout'));

            if ($response->status() === 401 && $this->refresh($session)) {
                $this->http()->withToken((string) $session->get('access_token'))->post(Sso::url('api/logout'));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public function http(): PendingRequest
    {
        return Http::acceptJson()->timeout((int) config('sso.http_timeout', 5));
    }
}
