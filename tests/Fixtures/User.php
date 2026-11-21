<?php

namespace Nazar\SsoClient\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Nazar\SsoClient\Concerns\HasSso;

class User extends Authenticatable
{
    use HasSso;

    protected $table = 'users';

    protected $guarded = [];
}
