<?php

namespace Tohawk89\SsoClient\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Tohawk89\SsoClient\TokenHandoff\IssuedToken;

/**
 * Creates and revokes the API tokens handed to SPA and mobile clients.
 * The package ships a Laravel Sanctum implementation; bind your own to use another token system.
 */
interface IssuesApiTokens
{
    public function issue(Authenticatable $user): IssuedToken;

    /**
     * The id of the token the request was authenticated with, or null if it wasn't a token issued here.
     */
    public function currentTokenId(Request $request): ?string;

    public function revoke(Authenticatable $user, string $tokenId): void;

    /**
     * Revoke every token issued by the handoff for this user.
     *
     * @return list<string> the revoked token ids
     */
    public function revokeAll(Authenticatable $user): array;
}
