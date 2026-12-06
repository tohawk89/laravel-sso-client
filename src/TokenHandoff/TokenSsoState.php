<?php

namespace Tohawk89\SsoClient\TokenHandoff;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\Cache;
use Tohawk89\SsoClient\Sso;

/**
 * The SSO sign-in (sub and SSO tokens) behind an API token: what the session holds
 * for a web sign-in, kept in the cache per token id.
 */
class TokenSsoState
{
    /**
     * Kept until the API token expires (`token_expires_at`, a Unix time), or until it's revoked.
     *
     * @param  array<string, mixed>  $state
     */
    public static function put(string $tokenId, array $state): void
    {
        $expiresAt = $state['token_expires_at'] ?? null;

        $expiresAt
            ? Cache::put(static::key($tokenId), $state, max(1, (int) $expiresAt - time()))
            : Cache::forever(static::key($tokenId), $state);
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(string $tokenId): ?array
    {
        $state = Cache::get(static::key($tokenId));

        return is_array($state) ? $state : null;
    }

    public static function forget(string $tokenId): void
    {
        Cache::forget(static::key($tokenId));
    }

    /**
     * Held while checking with the SSO server, so parallel requests don't spend the same refresh token.
     */
    public static function lock(string $tokenId): Lock
    {
        return Cache::lock(static::key($tokenId).':lock', 10);
    }

    /**
     * An in-memory session holding the state, so SsoSession and SsoServer can work on it.
     *
     * @param  array<string, mixed>  $state
     */
    public static function store(array $state = []): Store
    {
        $store = new Store('sso-token', new ArraySessionHandler(1));
        $store->put(Sso::SESSION, $state);

        return $store;
    }

    private static function key(string $tokenId): string
    {
        return 'sso:token:'.md5((string) config('sso.client_id')).':'.$tokenId;
    }
}
