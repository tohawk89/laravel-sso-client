<?php

namespace Tohawk89\SsoClient\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Optional helpers for your User model.
 */
trait HasSso
{
    public function isSsoUser(): bool
    {
        return filled($this->{config('sso.sso_id_column', 'sso_id')});
    }

    public function scopeWhereSsoId(Builder $query, string $ssoId): Builder
    {
        return $query->where(config('sso.sso_id_column', 'sso_id'), $ssoId);
    }
}
