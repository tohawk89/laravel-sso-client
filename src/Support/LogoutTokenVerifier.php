<?php

namespace Tohawk89\SsoClient\Support;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tohawk89\SsoClient\Sso;
use UnexpectedValueException;

/**
 * Verifies an OpenID Connect back-channel logout token (RS256) against the server's JWKS.
 */
class LogoutTokenVerifier
{
    public const EVENT = 'http://schemas.openid.net/event/backchannel-logout';

    /**
     * @return object the verified claims
     *
     * @throws UnexpectedValueException
     */
    public function verify(string $jwt): object
    {
        JWT::$leeway = 30;

        try {
            $claims = JWT::decode($jwt, JWK::parseKeySet($this->jwks()));
        } catch (UnexpectedValueException $e) {
            // The server may have rotated its key: refetch once.
            $claims = JWT::decode($jwt, JWK::parseKeySet($this->jwks(fresh: true)));
        }

        if (($claims->iss ?? null) !== Sso::issuer()) {
            throw new UnexpectedValueException('Wrong issuer.');
        }

        $aud = (array) ($claims->aud ?? []);
        if (! in_array((string) config('sso.client_id'), $aud, true)) {
            throw new UnexpectedValueException('Token is for another client.');
        }

        if (blank($claims->sub ?? null) || ! isset($claims->events) || ! property_exists($claims->events, self::EVENT)) {
            throw new UnexpectedValueException('Not a logout token.');
        }

        if (isset($claims->nonce)) {
            throw new UnexpectedValueException('Logout tokens must not contain a nonce.');
        }

        if (blank($claims->jti ?? null) || ! Cache::add('sso:jti:'.$claims->jti, true, now()->addMinutes(10))) {
            throw new UnexpectedValueException('Token replayed.');
        }

        return $claims;
    }

    /**
     * @return array<string, mixed>
     */
    private function jwks(bool $fresh = false): array
    {
        $key = 'sso:jwks:'.md5(Sso::issuer());

        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, now()->addHour(), fn () => Http::acceptJson()
            ->timeout((int) config('sso.http_timeout', 5))
            ->get(Sso::url('.well-known/jwks.json'))
            ->throw()
            ->json());
    }
}
