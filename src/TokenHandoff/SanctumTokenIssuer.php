<?php

namespace Tohawk89\SsoClient\TokenHandoff;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use LogicException;
use Tohawk89\SsoClient\Contracts\IssuesApiTokens;

/**
 * Laravel Sanctum personal access tokens. The user model needs the HasApiTokens trait.
 */
class SanctumTokenIssuer implements IssuesApiTokens
{
    public function issue(Authenticatable $user): IssuedToken
    {
        if (! method_exists($user, 'createToken')) {
            throw new LogicException('The SSO token handoff needs Laravel Sanctum: install laravel/sanctum and add the Laravel\Sanctum\HasApiTokens trait to '.$user::class.'.');
        }

        $minutes = config('sso.token_handoff.token_expires_in');
        $expiresAt = $minutes ? now()->addMinutes((int) $minutes) : null;

        $token = $user->createToken($this->name(), (array) config('sso.token_handoff.token_abilities', ['*']), $expiresAt);

        return new IssuedToken($token->plainTextToken, (string) $token->accessToken->getKey(), $expiresAt);
    }

    public function currentTokenId(Request $request): ?string
    {
        $user = $request->user();
        $token = $user && method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;

        // A TransientToken (Sanctum cookie auth) is not a stored token.
        if (! $token instanceof Model || $token->getAttribute('name') !== $this->name()) {
            return null;
        }

        return (string) $token->getKey();
    }

    public function revoke(Authenticatable $user, string $tokenId): void
    {
        if (method_exists($user, 'tokens')) {
            $user->tokens()->whereKey($tokenId)->delete();
        }
    }

    public function revokeAll(Authenticatable $user): array
    {
        if (! method_exists($user, 'tokens')) {
            return [];
        }

        $ids = $user->tokens()->where('name', $this->name())->pluck('id')->map(fn ($id) => (string) $id)->all();

        $user->tokens()->whereKey($ids)->delete();

        return $ids;
    }

    private function name(): string
    {
        return (string) config('sso.token_handoff.token_name', 'sso-handoff');
    }
}
