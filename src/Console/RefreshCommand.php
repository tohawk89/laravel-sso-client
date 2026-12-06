<?php

namespace Tohawk89\SsoClient\Console;

use Illuminate\Console\Command;
use Tohawk89\SsoClient\Sso;
use Tohawk89\SsoClient\Support\ServerConfig;

class RefreshCommand extends Command
{
    protected $signature = 'sso:refresh';

    protected $description = 'Fetch this app\'s settings from the SSO server again (clears the cached copy)';

    public function handle(): int
    {
        if (! Sso::configured()) {
            $this->components->error('Missing in .env: '.implode(', ', Sso::missingConfig()));

            return self::FAILURE;
        }

        ServerConfig::forget();
        $profile = ServerConfig::profile();

        $this->components->twoColumnDetail('SSO profile page', $profile['enabled'] ? '<fg=green>on</>' : 'off');
        if ($profile['enabled']) {
            $this->components->twoColumnDetail('Paths', implode(', ', $profile['paths']) ?: '–');
        }

        $this->components->info('Settings refreshed.');

        return self::SUCCESS;
    }
}
