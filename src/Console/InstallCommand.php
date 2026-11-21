<?php

namespace Tohawk89\SsoClient\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;
use Tohawk89\SsoClient\Sso;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\info;
use function Laravel\Prompts\intro;
use function Laravel\Prompts\note;
use function Laravel\Prompts\outro;
use function Laravel\Prompts\table;
use function Laravel\Prompts\warning;

/**
 * Safe to run again after upgrading the package: it adds what is new
 * (config options, migrations, .env keys) and leaves existing settings
 * and database data alone.
 */
class InstallCommand extends Command
{
    protected $signature = 'sso:install
        {--force : Replace config/sso.php with the latest version (a backup is kept)}
        {--no-migrate : Publish migrations but do not run them}';

    protected $description = 'Install or update the SSO client: config, migrations, .env keys and the User model';

    private const MIGRATION_PREFIX = '/^\d{4}_\d{2}_\d{2}_\d{6}_/';

    /** @var list<array{string, string}> */
    private array $done = [];

    public function __construct(private readonly Filesystem $files)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $updating = $this->files->exists(config_path('sso.php'));

        intro($updating ? 'Updating the SSO client' : 'Installing the SSO client');

        if ($updating) {
            note('Existing install found. New options and migrations are added; your settings and data are kept.');
        }

        // Ask everything up front, before any sub-command runs.
        $replaceConfig = $this->shouldReplaceConfig();
        $addTrait = $this->shouldAddTrait();

        $this->publishConfig($replaceConfig);
        $this->publishMigrations();
        $this->addEnvKeys();

        if ($addTrait) {
            $this->addTraitToUserModel();
        } elseif ($this->files->exists(app_path('Models/User.php'))) {
            $hasTrait = str_contains($this->files->get(app_path('Models/User.php')), 'HasSso');
            $this->done[] = ['App\Models\User', $hasTrait ? 'HasSso already added' : 'skipped'];
        }

        table(['Step', 'Result'], $this->done);

        $this->runPendingMigrations();

        $this->printNextSteps($updating);

        return self::SUCCESS;
    }

    // ---- Config ----------------------------------------------------------

    private function shouldReplaceConfig(): bool
    {
        $published = config_path('sso.php');

        if (! $this->files->exists($published)) {
            return false;
        }

        if ($this->option('force')) {
            return true;
        }

        $missing = $this->missingConfigKeys($published);

        if ($missing === []) {
            return false;
        }

        warning('config/sso.php is missing new options: '.implode(', ', $missing).'. They already work with their defaults.');

        return $this->input->isInteractive() && confirm(
            label: 'Replace config/sso.php with the latest version?',
            default: false,
            hint: 'Your current file is kept as config/sso.php.bak. Values set in .env are not affected.',
        );
    }

    /** @return list<string> */
    private function missingConfigKeys(string $published): array
    {
        try {
            $current = require $published;
        } catch (Throwable) {
            return [];
        }

        $latest = require $this->packagePath('config/sso.php');

        return is_array($current) ? array_values(array_diff(array_keys($latest), array_keys($current))) : [];
    }

    private function publishConfig(bool $replace): void
    {
        $target = config_path('sso.php');

        if (! $this->files->exists($target)) {
            $this->files->ensureDirectoryExists(dirname($target));
            $this->files->copy($this->packagePath('config/sso.php'), $target);
            $this->done[] = ['config/sso.php', 'published'];

            return;
        }

        if (! $replace) {
            $this->done[] = ['config/sso.php', 'kept'];

            return;
        }

        $this->files->copy($target, $target.'.bak');
        $this->files->copy($this->packagePath('config/sso.php'), $target);
        $this->done[] = ['config/sso.php', 'replaced (backup: config/sso.php.bak)'];
    }

    // ---- Migrations ------------------------------------------------------

    /**
     * Copy each package migration that the app does not have yet, with a fresh
     * timestamp (like vendor:publish). A migration is matched by its name
     * without the timestamp, so re-running never publishes a duplicate.
     */
    private function publishMigrations(): void
    {
        $directory = database_path('migrations');
        $this->files->ensureDirectoryExists($directory);

        $timestamp = now();

        foreach ($this->files->files($this->packagePath('database/migrations')) as $file) {
            $name = preg_replace(self::MIGRATION_PREFIX, '', $file->getFilename());

            if ($this->renameLegacyMigration($directory, $name, $timestamp)) {
                continue;
            }

            if ($this->files->glob($directory.'/*_'.$name) !== []) {
                $this->done[] = ["Migration {$name}", 'already published'];

                continue;
            }

            $timestamp = $timestamp->addSecond();
            $this->files->copy($file->getPathname(), $directory.'/'.$timestamp->format('Y_m_d_His').'_'.$name);
            $this->done[] = ["Migration {$name}", 'published'];
        }
    }

    /**
     * Version 0.1.0 published migrations without a timestamp. Give the file a
     * standard name and update its row in the migrations table, so Laravel
     * still sees it as already run.
     */
    private function renameLegacyMigration(string $directory, string $name, &$timestamp): bool
    {
        $legacy = $directory.'/'.$name;

        if (! $this->files->exists($legacy)) {
            return false;
        }

        $timestamp = $timestamp->addSecond();
        $newName = $timestamp->format('Y_m_d_His').'_'.$name;

        // Use the latest package version of the file; it is safe to re-run.
        $this->files->copy($this->packagePath('database/migrations/'.$this->packageMigrationFile($name)), $directory.'/'.$newName);
        $this->files->delete($legacy);

        try {
            DB::table($this->migrationsTable())
                ->where('migration', Str::beforeLast($name, '.php'))
                ->update(['migration' => Str::beforeLast($newName, '.php')]);
        } catch (Throwable) {
            // No database yet: fine, the migration skips work that is already done.
        }

        $this->done[] = ["Migration {$name}", "renamed to {$newName}"];

        return true;
    }

    private function packageMigrationFile(string $name): string
    {
        foreach ($this->files->files($this->packagePath('database/migrations')) as $file) {
            if (preg_replace(self::MIGRATION_PREFIX, '', $file->getFilename()) === $name) {
                return $file->getFilename();
            }
        }

        return $name;
    }

    /** @return list<string> Names of the app's SSO migrations that have not run yet. */
    private function pendingMigrations(): array
    {
        $names = collect($this->files->files($this->packagePath('database/migrations')))
            ->map(fn ($file) => preg_replace(self::MIGRATION_PREFIX, '', $file->getFilenameWithoutExtension()));

        $published = collect($this->files->files(database_path('migrations')))
            ->map(fn ($file) => $file->getFilenameWithoutExtension())
            ->filter(fn ($migration) => $names->contains(preg_replace(self::MIGRATION_PREFIX, '', $migration)));

        try {
            $migrator = $this->laravel['migrator'];
            $ran = $migrator->repositoryExists() ? $migrator->getRepository()->getRan() : [];
        } catch (Throwable) {
            $ran = [];
        }

        return $published->diff($ran)->values()->all();
    }

    private function runPendingMigrations(): void
    {
        $pending = $this->pendingMigrations();

        if ($pending === []) {
            info('Database is up to date.');

            return;
        }

        if ($this->option('no-migrate')) {
            note('Run `php artisan migrate` to apply: '.implode(', ', $pending));

            return;
        }

        if ($this->input->isInteractive() && ! confirm('Run '.count($pending).' pending SSO migration(s) now?', default: true)) {
            note('Run `php artisan migrate` later to apply them.');

            return;
        }

        $this->call('migrate', ['--force' => true]);

        // A sub-command re-points Laravel Prompts at its own output; take it back.
        $this->configurePrompts($this->input);
    }

    private function migrationsTable(): string
    {
        $config = config('database.migrations');

        return is_array($config) ? ($config['table'] ?? 'migrations') : ($config ?: 'migrations');
    }

    // ---- .env ------------------------------------------------------------

    private function addEnvKeys(): void
    {
        $keys = [
            'SSO_ENABLED' => 'false',
            'SSO_URL' => '',
            'SSO_CLIENT_ID' => '',
            'SSO_CLIENT_SECRET' => '',
            'SSO_ALLOW_LOCAL_LOGIN' => 'false',
            'SSO_LOGOUT_MODE' => 'auto',
        ];

        foreach (['.env', '.env.example'] as $file) {
            $path = base_path($file);

            if (! $this->files->exists($path)) {
                continue;
            }

            $contents = $this->files->get($path);
            $missing = collect($keys)->reject(fn ($value, $key) => preg_match('/^'.$key.'=/m', $contents));

            if ($missing->isEmpty()) {
                $this->done[] = [$file, 'SSO keys already present'];

                continue;
            }

            $eol = str_contains($contents, "\r\n") ? "\r\n" : "\n";
            $block = $missing->map(fn ($value, $key) => "{$key}={$value}")->implode($eol);

            $this->files->put($path, rtrim($contents, "\r\n").$eol.$eol.$block.$eol);
            $this->done[] = [$file, 'added '.$missing->keys()->implode(', ')];
        }
    }

    // ---- User model ------------------------------------------------------

    private function shouldAddTrait(): bool
    {
        $path = app_path('Models/User.php');

        if (! $this->files->exists($path)) {
            warning('app/Models/User.php not found; add Tohawk89\SsoClient\Concerns\HasSso to your user model yourself (optional).');

            return false;
        }

        if (str_contains($this->files->get($path), 'HasSso')) {
            return false;
        }

        return ! $this->input->isInteractive() || confirm('Add the HasSso trait to App\Models\User?', default: true);
    }

    private function addTraitToUserModel(): void
    {
        $path = app_path('Models/User.php');
        $contents = $this->files->get($path);
        $eol = str_contains($contents, "\r\n") ? "\r\n" : "\n";

        $updated = preg_replace(
            '/^namespace App\\\\Models;\R/m',
            'namespace App\\Models;'.$eol.$eol.'use Tohawk89\\SsoClient\\Concerns\\HasSso;'.$eol,
            $contents,
            1,
        );

        $updated = preg_replace(
            '/(class User extends [^{]+\{\R)([ \t]*)/',
            '$1$2use HasSso;'.$eol.'$2',
            $updated,
            1,
            $count,
        );

        if (! $count) {
            warning('Could not edit App\Models\User; add `use Tohawk89\SsoClient\Concerns\HasSso;` to it yourself.');

            return;
        }

        $this->files->put($path, $updated);
        $this->done[] = ['App\Models\User', 'added HasSso'];
    }

    // ---- Output ----------------------------------------------------------

    private function printNextSteps(bool $updating): void
    {
        table(['URL for the SSO admin', ''], [
            ['Callback URL', Sso::callbackUrl()],
            ['Back-channel logout URL', url(config('sso.backchannel_path', 'sso/backchannel-logout'))],
        ]);

        if (! $updating || ! Sso::active()) {
            note(implode(PHP_EOL, array_filter([
                '- In the SSO admin: Sites > your site > Add environment, and use the URLs above.',
                '- Paste the generated SSO_URL, SSO_CLIENT_ID, SSO_CLIENT_SECRET into .env and set SSO_ENABLED=true.',
                '- Until then this app keeps its normal Laravel login.',
                '- When active, /login goes to SSO and register / password reset routes are blocked (SSO_ALLOW_LOCAL_LOGIN=false).',
                $this->detectedStack(),
            ])));
        }

        outro('Done. Check the setup any time with: php artisan sso:test');
    }

    private function detectedStack(): ?string
    {
        return match (true) {
            file_exists(config_path('fortify.php')) => '- Fortify detected: its /login and /logout are replaced by SSO while SSO is active.',
            file_exists(base_path('routes/auth.php')) => '- Breeze / starter kit auth routes detected: /login and /logout are replaced by SSO while SSO is active.',
            default => null,
        };
    }

    private function packagePath(string $path): string
    {
        return dirname(__DIR__, 2).'/'.$path;
    }
}
