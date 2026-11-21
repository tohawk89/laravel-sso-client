<?php

namespace Tohawk89\SsoClient\Socialite;

use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User;
use Tohawk89\SsoClient\Sso;

/**
 * Socialite driver for the SSO server: authorization code + PKCE (S256).
 * Uses Laravel's HTTP client so it can be faked in tests.
 */
class SsoProvider extends AbstractProvider
{
    protected $usesPKCE = true;

    protected $scopes = [];

    protected $scopeSeparator = ' ';

    protected function getAuthUrl($state)
    {
        return $this->buildAuthUrlFromBase(Sso::url('oauth/authorize'), $state);
    }

    protected function getTokenUrl()
    {
        return Sso::url('oauth/token');
    }

    public function getAccessTokenResponse($code)
    {
        return Http::asForm()
            ->acceptJson()
            ->timeout((int) config('sso.http_timeout', 5))
            ->post($this->getTokenUrl(), $this->getTokenFields($code))
            ->throw()
            ->json();
    }

    protected function getRefreshTokenResponse($refreshToken)
    {
        return Http::asForm()
            ->acceptJson()
            ->timeout((int) config('sso.http_timeout', 5))
            ->post($this->getTokenUrl(), [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ])
            ->throw()
            ->json();
    }

    protected function getUserByToken($token)
    {
        return Http::withToken($token)
            ->acceptJson()
            ->timeout((int) config('sso.http_timeout', 5))
            ->get(Sso::url('api/user'))
            ->throw()
            ->json();
    }

    protected function mapUserToObject(array $user)
    {
        return (new User)->setRaw($user)->map([
            'id' => (string) ($user['sub'] ?? $user['id']),
            'name' => $user['name'] ?? null,
            'email' => $user['email'] ?? null,
            'avatar' => $user['avatar'] ?? null,
        ]);
    }
}
