<?php

namespace Tohawk89\SsoClient;

use Illuminate\Auth\Events\Logout;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Laravel\Socialite\Contracts\Factory as SocialiteFactory;
use Tohawk89\SsoClient\Console\InstallCommand;
use Tohawk89\SsoClient\Console\RefreshCommand;
use Tohawk89\SsoClient\Console\TestCommand;
use Tohawk89\SsoClient\Contracts\IssuesApiTokens;
use Tohawk89\SsoClient\Events\SsoUserLoggedOut;
use Tohawk89\SsoClient\Http\Middleware\BlockLocalAuthentication;
use Tohawk89\SsoClient\Http\Middleware\EnsureSsoSessionIsValid;
use Tohawk89\SsoClient\Http\Middleware\EnsureSsoTokenIsValid;
use Tohawk89\SsoClient\Http\Middleware\RedirectToSsoProfile;
use Tohawk89\SsoClient\Listeners\NotifySsoServerOfLogout;
use Tohawk89\SsoClient\Listeners\RevokeHandoffTokens;
use Tohawk89\SsoClient\Socialite\SsoProvider;
use Tohawk89\SsoClient\TokenHandoff\SanctumTokenIssuer;
use Tohawk89\SsoClient\TokenHandoff\TokenHandoff;

class SsoClientServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/sso.php', 'sso');

        $this->app->bindIf(IssuesApiTokens::class, SanctumTokenIssuer::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'sso');

        if ($this->app->runningInConsole()) {
            $this->commands([InstallCommand::class, TestCommand::class, RefreshCommand::class]);

            $this->publishes([__DIR__.'/../config/sso.php' => config_path('sso.php')], 'sso-config');
            $this->publishesMigrations([__DIR__.'/../database/migrations' => database_path('migrations')], 'sso-migrations');
            $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/sso')], 'sso-views');
        }

        $this->registerSocialiteDriver();

        // Always available, so API routes using it keep working while SSO is switched off.
        $this->app['router']->aliasMiddleware('sso.token', EnsureSsoTokenIsValid::class);

        // Installed but not switched on (or not configured yet): stay out of the way,
        // so the app keeps its normal Laravel login.
        if (! Sso::active()) {
            if (Sso::enabled()) {
                Log::warning('SSO is enabled but not configured; missing: '.implode(', ', Sso::missingConfig()).'. Using normal Laravel login.');
            }

            return;
        }

        $this->registerRoutes();
        $this->registerMiddleware();

        Event::listen(Logout::class, NotifySsoServerOfLogout::class);

        if (TokenHandoff::enabled()) {
            Event::listen(SsoUserLoggedOut::class, RevokeHandoffTokens::class);
        }
    }

    private function registerSocialiteDriver(): void
    {
        $this->callAfterResolving(SocialiteFactory::class, function ($socialite) {
            $socialite->extend('sso', fn () => $socialite->buildProvider(SsoProvider::class, [
                'client_id' => config('sso.client_id'),
                'client_secret' => config('sso.client_secret'),
                'redirect' => Sso::callbackUrl(),
            ]));
        });
    }

    /**
     * Registered after the app's own routes, so /login and /logout from
     * Breeze, Fortify or a starter kit are replaced (same URI + same name, last one wins).
     */
    private function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        $this->app->booted(function () {
            $this->loadRoutesFrom(__DIR__.'/../routes/sso.php');
            $this->app['router']->getRoutes()->refreshNameLookups();
        });
    }

    /**
     * Added through the HTTP kernel (not only the router), because the kernel
     * re-syncs its middleware groups onto the router when it boots.
     */
    private function registerMiddleware(): void
    {
        $middleware = [EnsureSsoSessionIsValid::class];

        if (! Sso::localLoginAllowed()) {
            $middleware[] = BlockLocalAuthentication::class;
        }

        $this->app->afterResolving(Kernel::class, function ($kernel) use ($middleware) {
            foreach ($middleware as $class) {
                $kernel->appendMiddlewareToGroup('web', $class);
            }
        });

        if ($this->app->resolved(Kernel::class)) {
            foreach ($middleware as $class) {
                $this->app->make(Kernel::class)->appendMiddlewareToGroup('web', $class);
            }
        }

        // Global, so /profile is handed to the SSO server even when the app has no such route.
        $this->app->afterResolving(Kernel::class, fn ($kernel) => $kernel->pushMiddleware(RedirectToSsoProfile::class));

        if ($this->app->resolved(Kernel::class)) {
            $this->app->make(Kernel::class)->pushMiddleware(RedirectToSsoProfile::class);
        }
    }
}
