<?php

namespace Tohawk89\SsoClient\Support;

use Illuminate\Support\Facades\Cache;

/**
 * "This SSO user was logged out at <time>". Written by the back-channel endpoint,
 * read by the middleware on every request. Works with any session driver.
 */
class LogoutMarker
{
    public static function mark(string $sub): void
    {
        Cache::put(static::key($sub), microtime(true), now()->addDays(31));
    }

    public static function loggedOutAfter(string $sub, float $loggedInAt): bool
    {
        $at = Cache::get(static::key($sub));

        return $at !== null && (float) $at > $loggedInAt;
    }

    private static function key(string $sub): string
    {
        return 'sso:logout:'.md5((string) config('sso.client_id')).':'.$sub;
    }
}
