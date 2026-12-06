<?php

namespace Tohawk89\SsoClient\Tests\Fixtures;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Tohawk89\SsoClient\Contracts\IssuesApiTokens;
use Tohawk89\SsoClient\TokenHandoff\IssuedToken;

/**
 * Stands in for Sanctum: tokens kept in memory, read from the bearer header.
 */
class FakeTokenIssuer implements IssuesApiTokens
{
    /** @var array<string, array{id: string, user_id: mixed}> plain-text token => token */
    public array $tokens = [];

    private int $nextId = 1;

    public function issue(Authenticatable $user): IssuedToken
    {
        $id = (string) $this->nextId++;
        $plain = $id.'|'.Str::random(20);

        $this->tokens[$plain] = ['id' => $id, 'user_id' => $user->getAuthIdentifier()];

        return new IssuedToken($plain, $id);
    }

    public function user(Request $request): ?User
    {
        $token = $this->tokens[(string) $request->bearerToken()] ?? null;

        return $token ? User::find($token['user_id']) : null;
    }

    public function currentTokenId(Request $request): ?string
    {
        return $this->tokens[(string) $request->bearerToken()]['id'] ?? null;
    }

    public function revoke(Authenticatable $user, string $tokenId): void
    {
        $this->tokens = array_filter($this->tokens, fn (array $token) => $token['id'] !== $tokenId);
    }

    public function revokeAll(Authenticatable $user): array
    {
        $ids = [];

        foreach ($this->tokens as $plain => $token) {
            if ($token['user_id'] === $user->getAuthIdentifier()) {
                $ids[] = $token['id'];
                unset($this->tokens[$plain]);
            }
        }

        return $ids;
    }
}
