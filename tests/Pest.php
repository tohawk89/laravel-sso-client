<?php

use Firebase\JWT\JWT;
use Tohawk89\SsoClient\Tests\Handoff\HandoffTestCase;
use Tohawk89\SsoClient\Tests\Inactive\InactiveTestCase;
use Tohawk89\SsoClient\Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');
pest()->extend(InactiveTestCase::class)->in('Inactive');
pest()->extend(HandoffTestCase::class)->in('Handoff');

/**
 * An RSA key pair + matching JWKS, standing in for the SSO server's Passport keys.
 */
function ssoKeys(): array
{
    static $keys;

    if ($keys) {
        return $keys;
    }

    // Test-only key (generating one needs an openssl.cnf, which Windows PHP builds often lack).
    $private = file_get_contents(__DIR__.'/Fixtures/test-private.key');
    $details = openssl_pkey_get_details(openssl_pkey_get_private($private));
    $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');

    return $keys = [
        'private' => $private,
        'jwks' => ['keys' => [[
            'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'test-key',
            'n' => $b64($details['rsa']['n']), 'e' => $b64($details['rsa']['e']),
        ]]],
    ];
}

function logoutToken(array $overrides = []): string
{
    return JWT::encode(array_merge([
        'iss' => 'https://sso.example.com',
        'aud' => 'client-123',
        'sub' => '42',
        'iat' => time(),
        'exp' => time() + 120,
        'jti' => bin2hex(random_bytes(8)),
        'events' => ['http://schemas.openid.net/event/backchannel-logout' => new stdClass],
    ], $overrides), ssoKeys()['private'], 'RS256', 'test-key');
}
