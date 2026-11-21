<?php

namespace Tohawk89\SsoClient;

/**
 * Small helper around the package config.
 */
class Sso
{
    /** Session keys */
    public const SESSION = 'sso';

    public static function enabled(): bool
    {
        return (bool) config('sso.enabled');
    }

    public static function configured(): bool
    {
        return filled(config('sso.url')) && filled(config('sso.client_id')) && filled(config('sso.client_secret'));
    }

    /**
     * True only when SSO is switched on and fully configured.
     * Until then the app keeps its normal Laravel login.
     */
    public static function active(): bool
    {
        return static::enabled() && static::configured();
    }

    public static function localLoginAllowed(): bool
    {
        return (bool) config('sso.allow_local_login');
    }

    public static function url(string $path = ''): string
    {
        return rtrim((string) config('sso.url'), '/').'/'.ltrim($path, '/');
    }

    /**
     * The callback URL registered on the SSO server. SSO_REDIRECT_URI overrides it
     * (useful behind a proxy / load balancer that hides the real scheme or host).
     */
    public static function callbackUrl(): string
    {
        return config('sso.redirect_uri') ?: url(config('sso.callback_path', 'sso/callback'));
    }

    public static function issuer(): string
    {
        return rtrim((string) config('sso.url'), '/');
    }

    public static function polls(): bool
    {
        return config('sso.logout_mode', 'auto') !== 'backchannel';
    }

    /**
     * @return list<string>
     */
    public static function missingConfig(): array
    {
        return collect(['url' => 'SSO_URL', 'client_id' => 'SSO_CLIENT_ID', 'client_secret' => 'SSO_CLIENT_SECRET'])
            ->filter(fn ($env, $key) => blank(config("sso.{$key}")))
            ->values()
            ->all();
    }
}
