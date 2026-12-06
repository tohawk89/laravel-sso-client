<?php

namespace Tohawk89\SsoClient\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * With SSO_REMEMBER, Laravel's remember-me cookie signs a user back in after their session
 * expired, but the new session has no SSO sign-in to check. This keeps a copy of the SSO
 * sign-in per device (cache + cookie, same lifetime as remember-me), so it can be restored.
 */
class RememberedSsoSession
{
    public const COOKIE = 'sso_remember';

    public static function start(SsoSession $sso): void
    {
        $id = Str::random(40);

        $sso->put('remember_id', $id);
        static::save($sso);

        Cookie::queue(static::COOKIE, $id, static::minutes());
    }

    /**
     * Keep the copy up to date when the session's SSO tokens are refreshed or checked.
     */
    public static function save(SsoSession $sso): void
    {
        $id = $sso->get('remember_id');

        if (filled($id)) {
            Cache::put(static::key($id), $sso->all(), now()->addMinutes(static::minutes()));
        }
    }

    /**
     * Put the device's SSO sign-in back into a session started by the remember-me cookie.
     */
    public static function restore(Request $request, SsoSession $sso, Authenticatable $user): bool
    {
        $id = (string) $request->cookie(static::COOKIE, '');
        $data = $id !== '' ? Cache::get(static::key($id)) : null;

        if (! is_array($data) || (string) ($data['sub'] ?? '') !== (string) $user->{config('sso.sso_id_column', 'sso_id')}) {
            return false;
        }

        $sso->fill($data);

        return true;
    }

    public static function hasCookie(Request $request): bool
    {
        return filled($request->cookie(static::COOKIE));
    }

    public static function forget(SsoSession $sso): void
    {
        $id = $sso->get('remember_id');

        if (blank($id)) {
            return;
        }

        Cache::forget(static::key($id));
        Cookie::queue(Cookie::forget(static::COOKIE));
    }

    private static function minutes(): int
    {
        return (int) config('auth.guards.'.config('auth.defaults.guard').'.remember', 576000);
    }

    private static function key(string $id): string
    {
        return 'sso:remember:'.md5((string) config('sso.client_id')).':'.hash('sha256', $id);
    }
}
