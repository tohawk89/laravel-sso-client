<?php

namespace Tohawk89\SsoClient\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Tohawk89\SsoClient\Concerns\HasSso;

class User extends Authenticatable
{
    use HasSso;

    protected $table = 'users';

    protected $guarded = [];
}
