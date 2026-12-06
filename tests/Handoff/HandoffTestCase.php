<?php

namespace Tohawk89\SsoClient\Tests\Handoff;

use Illuminate\Support\Facades\Route;
use Tohawk89\SsoClient\Contracts\IssuesApiTokens;
use Tohawk89\SsoClient\Tests\Fixtures\FakeTokenIssuer;
use Tohawk89\SsoClient\Tests\TestCase;

class HandoffTestCase extends TestCase
{
    protected function ssoConfig(): array
    {
        return ['token_handoff' => array_merge((require __DIR__.'/../../config/sso.php')['token_handoff'], [
            'enabled' => true,
            'allowed_redirects' => ['https://game.example.com/', 'http://localhost:5173/*', 'com.example.game://auth'],
            'guard' => 'handoff-test',
        ])];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app->singleton(IssuesApiTokens::class, FakeTokenIssuer::class);

        $app['config']->set('auth.guards.handoff-test', ['driver' => 'handoff-test']);
        $app->afterResolving('auth', fn ($auth) => $auth->viaRequest(
            'handoff-test',
            fn ($request) => $app->make(IssuesApiTokens::class)->user($request),
        ));
    }

    protected function defineRoutes($router): void
    {
        parent::defineRoutes($router);

        // An API route of the app, as a SPA or mobile client would call it.
        Route::get('/api/me', fn () => ['email' => auth()->user()->email])
            ->middleware(['auth:handoff-test', 'sso.token']);
    }
}
