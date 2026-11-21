<?php

namespace Tohawk89\SsoClient\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;
use Laravel\Socialite\Two\User as SocialiteUser;

/**
 * Fired after every SSO sign-in. Listen to it to map roles, teams, etc.
 */
class SsoUserSynced
{
    use Dispatchable;

    public function __construct(
        public Authenticatable $user,
        public SocialiteUser $ssoUser,
        public bool $wasCreated,
    ) {}
}
