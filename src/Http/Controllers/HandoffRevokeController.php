<?php

namespace Tohawk89\SsoClient\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tohawk89\SsoClient\Contracts\IssuesApiTokens;
use Tohawk89\SsoClient\Support\SsoServer;
use Tohawk89\SsoClient\Support\SsoSession;
use Tohawk89\SsoClient\TokenHandoff\TokenSsoState;

/**
 * DELETE /sso/handoff/token – the client signs out: revoke its token and, like a web
 * logout, tell the SSO server so the user is signed out everywhere.
 */
class HandoffRevokeController
{
    public function __invoke(Request $request, IssuesApiTokens $tokens, SsoServer $server): Response
    {
        $tokenId = $tokens->currentTokenId($request);

        if ($tokenId !== null) {
            $state = TokenSsoState::get($tokenId);

            $tokens->revoke($request->user(), $tokenId);
            TokenSsoState::forget($tokenId);

            if ($state && config('sso.token_handoff.global_logout', true)) {
                $server->logout(new SsoSession(TokenSsoState::store($state)));
            }
        }

        return response()->noContent();
    }
}
