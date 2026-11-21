<?php

namespace Tohawk89\SsoClient\Console;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Tohawk89\SsoClient\Sso;

use function Laravel\Prompts\confirm;

class InstallCommand extends Command
{
    protected $signature = 'sso:install
        {--force : Overwrite the published config}
        {--no-migrate : Publish the migration but do not run it}';

    protected $description = 'Set up SSO login: config, migration, .env keys and the User model';

    public function handle(Filesystem $files): int
    {
        $this->components->info('Installing the SSO client');

        // 1. Config
        $this->callSilently('vendor:publish', ['--tag' => 'sso-config', '--force' => (bool) $this->option('force')]);
        $this->components->task('Published config/sso.php');

        // 2. Migration (users.sso_id)
        $alreadyPublished = collect($files->glob(database_path('migrations/*_add_sso_id_to_users_table.php')))->isNotEmpty();
        if (! $alreadyPublished) {
            $this->callSilently('vendor:publish', ['--tag' => 'sso-migrations']);
        }
        $this->components->task('Published the users.sso_id migration');

        if (! $this->option('no-migrate') && ($this->option('no-interaction') || confirm('Run the migration now?', true))) {
            $this->call('migrate', ['--force' => true]);
        }

        // 3. .env keys
        foreach ([base_path('.env'), base_path('.env.example')] as $path) {
            if ($files->exists($path)) {
                $this->appendEnvKeys($files, $path);
            }
        }
        $this->components->task('Added SSO_* keys to .env and .env.example');

        // 4. User model trait
        $this->addTraitToUserModel($files);

        // 5. What changes in this app
        $this->newLine();
        $this->components->twoColumnDetail('<fg=green>Callback URL</>', Sso::callbackUrl());
        $this->components->twoColumnDetail('<fg=green>Back-channel logout URL</>', url(config('sso.backchannel_path', 'sso/backchannel-logout')));
        $this->newLine();

        $this->components->bulletList(array_filter([
            'In the SSO admin: Sites > your site > Add environment, and use the URLs above.',
            'Paste the generated SSO_URL, SSO_CLIENT_ID, SSO_CLIENT_SECRET into .env and set SSO_ENABLED=true.',
            'Until then this app keeps its normal Laravel login.',
            'When active, /login goes to SSO, and register / password reset routes are blocked (SSO_ALLOW_LOCAL_LOGIN=false).',
            $this->detectedStack(),
            'Check the setup any time with: php artisan sso:test',
        ]));

        return self::SUCCESS;
    }

    private function appendEnvKeys(Filesystem $files, string $path): void
    {
        $contents = $files->get($path);
        $isExample = str_ends_with($path, '.example');

        $keys = [
            'SSO_ENABLED' => $isExample ? 'false' : 'false',
            'SSO_URL' => '',
            'SSO_CLIENT_ID' => '',
            'SSO_CLIENT_SECRET' => '',
            'SSO_ALLOW_LOCAL_LOGIN' => 'false',
            'SSO_LOGOUT_MODE' => 'auto',
        ];

        $missing = collect($keys)->reject(fn ($v, $key) => preg_match('/^'.$key.'=/m', $contents));

        if ($missing->isEmpty()) {
            return;
        }

        $block = "\n".$missing->map(fn ($v, $k) => "{$k}={$v}")->implode("\n")."\n";
        $files->put($path, rtrim($contents, "\n")."\n".$block);
    }

    private function addTraitToUserModel(Filesystem $files): void
    {
        $path = app_path('Models/User.php');

        if (! $files->exists($path)) {
            $this->components->warn('app/Models/User.php not found; add Tohawk89\SsoClient\Concerns\HasSso to your user model yourself (optional).');

            return;
        }

        $contents = $files->get($path);

        if (str_contains($contents, 'HasSso')) {
            return;
        }

        if (! $this->option('no-interaction') && ! confirm('Add the HasSso trait to App\Models\User?', true)) {
            return;
        }

        $contents = preg_replace('/^namespace App\\\\Models;\n/m', "namespace App\\Models;\n\nuse Tohawk89\\SsoClient\\Concerns\\HasSso;", $contents, 1);
        $contents = preg_replace('/(class User extends [^{]+\{\n)(\s*)/', "$1$2use HasSso;\n$2", $contents, 1);

        $files->put($path, $contents);
        $this->components->task('Added HasSso to App\Models\User');
    }

    private function detectedStack(): ?string
    {
        return match (true) {
            file_exists(config_path('fortify.php')) => 'Fortify detected: its /login and /logout are replaced by SSO while SSO is active.',
            file_exists(base_path('routes/auth.php')) => 'Breeze / starter kit auth routes detected: /login and /logout are replaced by SSO while SSO is active.',
            default => null,
        };
    }
}
