<?php

namespace Tohawk89\SsoClient\Tests\Inactive;

use Tohawk89\SsoClient\Tests\TestCase;

class InactiveTestCase extends TestCase
{
    protected function ssoConfig(): array
    {
        // Package installed, SSO_ENABLED=true, but credentials not filled in yet.
        return ['client_secret' => null];
    }
}
