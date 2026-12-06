<?php

namespace Tohawk89\SsoClient\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tohawk89\SsoClient\Sso;
use Throwable;

/**
 * Per-client settings that admins manage on the SSO server (GET api/client/config,
 * authenticated with this app's client ID and secret). Cached; if the server can't be
 * reached the result is empty, so nothing is redirected (fail open).
 */
class ServerConfig
{
    /**
     * @return array<string, mixed>
     */
    public static function get(): array
    {
        $key = static::cacheKey();
        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $config = Http::acceptJson()
                ->withBasicAuth((string) config('sso.client_id'), (string) config('sso.client_secret'))
                ->timeout((int) config('sso.http_timeout', 5))
                ->get(Sso::url('api/client/config'))
                ->throw()
                ->json();

            $config = is_array($config) ? $config : [];
            Cache::put($key, $config, now()->addSeconds(max(1, (int) config('sso.server_config_ttl', 600))));

            return $config;
        } catch (Throwable) {
            // Retry soon rather than hammering a server that is down.
            Cache::put($key, [], now()->addMinute());

            return [];
        }
    }

    /**
     * @return array{enabled: bool, paths: list<string>, url: ?string}
     */
    public static function profile(): array
    {
        $profile = (array) (static::get()['profile'] ?? []);

        return [
            'enabled' => (bool) ($profile['enabled'] ?? false),
            'paths' => array_values(array_filter((array) ($profile['paths'] ?? []), 'is_string')),
            'url' => is_string($profile['url'] ?? null) ? $profile['url'] : null,
        ];
    }

    public static function forget(): void
    {
        Cache::forget(static::cacheKey());
    }

    private static function cacheKey(): string
    {
        return 'sso:config:'.md5(Sso::issuer().'|'.config('sso.client_id'));
    }
}
