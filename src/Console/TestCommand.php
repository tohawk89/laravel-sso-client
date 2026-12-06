<?php

namespace Tohawk89\SsoClient\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Tohawk89\SsoClient\Sso;
use Tohawk89\SsoClient\Support\ServerConfig;
use Throwable;

class TestCommand extends Command
{
    protected $signature = 'sso:test';

    protected $description = 'Check the SSO configuration and the connection to the SSO server';

    public function handle(): int
    {
        if (! Sso::configured()) {
            $this->components->error('Missing in .env: '.implode(', ', Sso::missingConfig()));

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('SSO_ENABLED', Sso::enabled() ? '<fg=green>true</>' : '<fg=yellow>false (normal Laravel login is used)</>');
        $this->components->twoColumnDetail('SSO server', Sso::issuer());
        $this->components->twoColumnDetail('Callback URL', Sso::callbackUrl());
        $this->components->twoColumnDetail('Logout mode', config('sso.logout_mode'));

        try {
            $discovery = Http::acceptJson()->timeout(5)->get(Sso::url('.well-known/openid-configuration'));
        } catch (Throwable $e) {
            $this->components->error('Cannot reach the SSO server: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $discovery->successful()) {
            $this->components->error("SSO server answered HTTP {$discovery->status()} for its discovery document. Is SSO_URL right?");

            return self::FAILURE;
        }

        $this->components->task('SSO server reachable');

        // A fake code tells us whether the client ID + secret are accepted:
        // invalid_client = wrong credentials, anything else = credentials OK.
        $probe = Http::asForm()->acceptJson()->timeout(5)->post(Sso::url('oauth/token'), [
            'grant_type' => 'authorization_code',
            'client_id' => config('sso.client_id'),
            'client_secret' => config('sso.client_secret'),
            'redirect_uri' => Sso::callbackUrl(),
            'code' => 'sso-test-probe',
            'code_verifier' => str_repeat('a', 43),
        ]);

        if ($probe->json('error') === 'invalid_client') {
            $this->components->error('The SSO server rejected SSO_CLIENT_ID / SSO_CLIENT_SECRET.');

            return self::FAILURE;
        }

        $this->components->task('Client ID and secret accepted');

        ServerConfig::forget();
        $profile = ServerConfig::profile();
        $this->components->twoColumnDetail(
            'SSO profile page',
            $profile['enabled'] ? '<fg=green>on</> for /'.implode(', /', $profile['paths']) : 'off (set on the SSO server, per environment)',
        );

        $this->components->info('SSO is ready.');

        return self::SUCCESS;
    }
}
