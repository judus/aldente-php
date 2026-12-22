<?php

declare(strict_types=1);

namespace Werft\Studio;

use Illuminate\Foundation\Auth\User as Authenticatable;

final class User extends Authenticatable
{
    protected $hidden = ['password', 'remember_token'];
}
