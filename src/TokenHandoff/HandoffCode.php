<?php

namespace Tohawk89\SsoClient\TokenHandoff;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Short-lived, single-use codes the client swaps for an API token.
 * Only a hash of the code is used as the cache key.
 */
class HandoffCode
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public static function create(array $payload): string
    {
        $code = Str::random(64);

        Cache::put(static::key($code), $payload, now()->addSeconds((int) config('sso.token_handoff.code_ttl', 60)));

        return $code;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function pull(string $code): ?array
    {
        if ($code === '') {
            return null;
        }

        $payload = Cache::pull(static::key($code));

        return is_array($payload) ? $payload : null;
    }

    private static function key(string $code): string
    {
        return 'sso:handoff-code:'.hash('sha256', $code);
    }
}
