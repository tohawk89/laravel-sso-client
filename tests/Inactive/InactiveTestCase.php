<?php

namespace Nazar\SsoClient\Tests\Inactive;

use Nazar\SsoClient\Tests\TestCase;

class InactiveTestCase extends TestCase
{
    protected function ssoConfig(): array
    {
        // Package installed, SSO_ENABLED=true, but credentials not filled in yet.
        return ['client_secret' => null];
    }
}
