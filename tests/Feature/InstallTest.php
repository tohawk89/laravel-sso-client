<?php

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function cleanInstall(): void
{
    $files = new Filesystem;

    $files->delete(array_filter([
        config_path('sso.php'),
        config_path('sso.php.bak'),
        base_path('.env'),
        app_path('Models/User.php'),
        database_path('migrations/add_sso_id_to_users_table.php'),
        ...$files->glob(database_path('migrations/*_add_sso_id_to_users_table.php')),
    ], fn ($path) => $files->exists($path)));
}

function ssoMigrations(): array
{
    return array_map('basename', (new Filesystem)->glob(database_path('migrations/*add_sso_id_to_users_table.php')));
}

beforeEach(function () {
    cleanInstall();

    // A default Laravel 12 User model, with Windows line endings.
    (new Filesystem)->ensureDirectoryExists(app_path('Models'));
    file_put_contents(app_path('Models/User.php'), str_replace("\n", "\r\n", <<<'PHP'
        <?php

        namespace App\Models;

        use Illuminate\Foundation\Auth\User as Authenticatable;

        class User extends Authenticatable
        {
            protected $fillable = ['name', 'email', 'password'];
        }

        PHP));

    file_put_contents(base_path('.env'), "APP_NAME=Laravel\nSSO_URL=https://keep.me\n");
});

afterEach(fn () => cleanInstall());

it('installs config, a timestamped migration, env keys and the trait', function () {
    $this->artisan('sso:install', ['--no-interaction' => true, '--no-migrate' => true])->assertSuccessful();

    expect(config_path('sso.php'))->toBeFile();

    expect(ssoMigrations())->toHaveCount(1)
        ->and(ssoMigrations()[0])->toMatch('/^\d{4}_\d{2}_\d{2}_\d{6}_add_sso_id_to_users_table\.php$/');

    $env = file_get_contents(base_path('.env'));
    expect($env)->toContain('SSO_URL=https://keep.me')
        ->toContain('SSO_ENABLED=false')
        ->toContain('SSO_CLIENT_ID=')
        ->and(substr_count($env, 'SSO_URL='))->toBe(1);

    $user = file_get_contents(app_path('Models/User.php'));
    expect($user)->toContain("use Tohawk89\\SsoClient\\Concerns\\HasSso;\r\n")
        ->toContain("    use HasSso;\r\n");
});

it('can be run again without duplicating anything', function () {
    $this->artisan('sso:install', ['--no-interaction' => true, '--no-migrate' => true])->assertSuccessful();

    file_put_contents(config_path('sso.php'), str_replace("'auto'", "'custom'", file_get_contents(config_path('sso.php'))));
    $migrations = ssoMigrations();
    $env = file_get_contents(base_path('.env'));
    $user = file_get_contents(app_path('Models/User.php'));

    $this->artisan('sso:install', ['--no-interaction' => true, '--no-migrate' => true])->assertSuccessful();

    expect(ssoMigrations())->toBe($migrations)
        ->and(file_get_contents(base_path('.env')))->toBe($env)
        ->and(file_get_contents(app_path('Models/User.php')))->toBe($user)
        ->and(file_get_contents(config_path('sso.php')))->toContain("'custom'");
});

it('replaces the config with a backup when forced', function () {
    file_put_contents(config_path('sso.php'), "<?php return ['enabled' => true];");

    $this->artisan('sso:install', ['--no-interaction' => true, '--no-migrate' => true, '--force' => true])->assertSuccessful();

    expect(file_get_contents(config_path('sso.php.bak')))->toBe("<?php return ['enabled' => true];")
        ->and(require config_path('sso.php'))->toHaveKey('logout_mode');
});

it('upgrades a 0.1.0 untimestamped migration without re-running it', function () {
    // What 0.1.0 published and ran.
    copy(__DIR__.'/../../database/migrations/2025_01_01_000000_add_sso_id_to_users_table.php', database_path('migrations/add_sso_id_to_users_table.php'));
    if (! $this->app['migrator']->repositoryExists()) {
        $this->app['migrator']->getRepository()->createRepository();
    }
    $this->app['migrator']->getRepository()->log('add_sso_id_to_users_table', 1);

    DB::table('users')->insert(['name' => 'A', 'email' => 'a@example.com', 'password' => 'x', 'sso_id' => '42']);

    $this->artisan('sso:install', ['--no-interaction' => true])
        ->expectsOutputToContain('Database is up to date')
        ->assertSuccessful();

    expect(ssoMigrations())->toHaveCount(1)
        ->and(ssoMigrations()[0])->toMatch('/^\d{4}_\d{2}_\d{2}_\d{6}_add_sso_id_to_users_table\.php$/');

    $ran = DB::table('migrations')->where('migration', 'like', '%add_sso_id%')->pluck('migration')->all();
    expect($ran)->toBe([basename(ssoMigrations()[0], '.php')])
        ->and(DB::table('users')->value('sso_id'))->toBe('42');
});

it('skips the column when it already exists', function () {
    expect(Schema::hasColumn('users', 'sso_id'))->toBeTrue();

    (require __DIR__.'/../../database/migrations/2025_01_01_000000_add_sso_id_to_users_table.php')->up();

    expect(Schema::hasColumn('users', 'sso_id'))->toBeTrue();
});
