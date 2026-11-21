<?php

namespace Tohawk89\SsoClient\Listeners;

use Illuminate\Auth\Events\Logout;
use Tohawk89\SsoClient\Support\SsoServer;
use Tohawk89\SsoClient\Support\SsoSession;

/**
 * Any logout in this app (the package's /logout, a starter kit Livewire action,
 * your own code) tells the SSO server, which then signs the user out everywhere.
 */
class NotifySsoServerOfLogout
{
    private static bool $skip = false;

    public function __construct(private SsoServer $server) {}

    public static function skipNext(): void
    {
        static::$skip = true;
    }

    public function handle(Logout $event): void
    {
        if (static::$skip) {
            static::$skip = false;

            return;
        }

        $request = request();

        if (! $request->hasSession()) {
            return;
        }

        $sso = new SsoSession($request->session());

        if ($sso->active()) {
            $this->server->logout($sso);
        }
    }
}
