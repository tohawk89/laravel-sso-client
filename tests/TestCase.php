<?php

namespace Tohawk89\SsoClient\Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\SocialiteServiceProvider;
use Tohawk89\SsoClient\SsoClientServiceProvider;
use Tohawk89\SsoClient\Tests\Fixtures\User;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [SocialiteServiceProvider::class, SsoClientServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('app.url', 'https://client.example.com');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('cache.default', 'array');

        $app['config']->set('sso', array_merge($app['config']->get('sso'), [
            'enabled' => true,
            'url' => 'https://sso.example.com',
            'client_id' => 'client-123',
            'client_secret' => 'secret-xyz',
            'user_model' => User::class,
            'redirect_after_login' => '/dashboard',
            // Enabled in ProfileRedirectTest, so other tests make no config requests.
            'profile_redirect' => false,
        ], $this->ssoConfig()));
    }

    /** Override per test case to change the SSO config before the app boots. */
    protected function ssoConfig(): array
    {
        return [];
    }

    protected function afterRefreshingDatabase(): void
    {
        // A default Laravel users table, then the package's users.sso_id migration.
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        (require __DIR__.'/../database/migrations/2025_01_01_000000_add_sso_id_to_users_table.php')->up();
    }

    protected function defineRoutes($router): void
    {
        // What a typical app (Breeze / starter kit) already has.
        Route::middleware('web')->group(function () {
            Route::get('/', fn () => 'home')->name('home');
            Route::get('/dashboard', fn () => 'dashboard for '.auth()->user()?->email)->middleware('auth')->name('dashboard');
            Route::get('/register', fn () => 'register form')->middleware('guest')->name('register');
            Route::get('/login', fn () => 'local login form')->middleware('guest')->name('login');
        });
    }
}
