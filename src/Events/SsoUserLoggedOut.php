<?php

namespace Tohawk89\SsoClient\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired when the SSO server tells this app a user signed out (back-channel or failed session check).
 */
class SsoUserLoggedOut
{
    use Dispatchable;

    public function __construct(public string $sub, public string $reason) {}
}
