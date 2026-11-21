<?php

namespace Tohawk89\SsoClient\Actions;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tohawk89\SsoClient\Events\SsoUserSynced;
use Tohawk89\SsoClient\Exceptions\SsoUserNotAllowed;

/**
 * Find (by sso_id, then email) or create the local user for an SSO account.
 */
class SyncUser
{
    public function __invoke(SocialiteUser $ssoUser): Authenticatable
    {
        /** @var class-string<Model&Authenticatable> $model */
        $model = config('sso.user_model');
        $idColumn = config('sso.sso_id_column', 'sso_id');

        $user = $model::query()->where($idColumn, $ssoUser->getId())->first();

        if (! $user && config('sso.link_by_email') && filled($ssoUser->getEmail())) {
            $user = $model::query()->where('email', $ssoUser->getEmail())->whereNull($idColumn)->first();
        }

        $wasCreated = false;

        if (! $user) {
            if (! config('sso.auto_create_users')) {
                throw new SsoUserNotAllowed("No local account for {$ssoUser->getEmail()}.");
            }

            $user = new $model;
            // SSO users never sign in locally; give them an unusable random password
            // so the default NOT NULL password column needs no change.
            $user->forceFill(['password' => Hash::make(Str::random(64))]);
            $wasCreated = true;
        }

        $raw = $ssoUser->getRaw();
        $attributes = [$idColumn => (string) $ssoUser->getId()];

        foreach ((array) config('sso.sync_attributes', []) as $column => $field) {
            if (array_key_exists($field, $raw)) {
                $attributes[$column] = $raw[$field];
            }
        }

        if (! empty($raw['email_verified']) && $user->getConnection()->getSchemaBuilder()->hasColumn($user->getTable(), 'email_verified_at')) {
            $attributes['email_verified_at'] = $user->email_verified_at ?? now();
        }

        $user->forceFill($attributes)->save();

        SsoUserSynced::dispatch($user, $ssoUser, $wasCreated);

        return $user;
    }
}
