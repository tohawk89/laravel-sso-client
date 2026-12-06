<?php

namespace Tohawk89\SsoClient\Listeners;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Tohawk89\SsoClient\Contracts\IssuesApiTokens;
use Tohawk89\SsoClient\Events\SsoUserLoggedOut;
use Tohawk89\SsoClient\TokenHandoff\TokenSsoState;

/**
 * Signing out of SSO anywhere also revokes the user's handoff tokens (SPA and mobile clients).
 */
class RevokeHandoffTokens
{
    public function __construct(private IssuesApiTokens $tokens) {}

    public function handle(SsoUserLoggedOut $event): void
    {
        /** @var class-string<Model&Authenticatable> $model */
        $model = config('sso.user_model');
        $user = $model::query()->where(config('sso.sso_id_column', 'sso_id'), $event->sub)->first();

        if (! $user) {
            return;
        }

        foreach ($this->tokens->revokeAll($user) as $tokenId) {
            TokenSsoState::forget($tokenId);
        }
    }
}
