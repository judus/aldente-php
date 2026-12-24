<?php

declare(strict_types=1);

namespace Maduser\Aldente\Studio;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\HasApiTokens;

final class User extends Authenticatable
{
    /** @use HasApiTokens<HasAbilities> */
    use HasApiTokens;

    protected $hidden = ['password', 'remember_token'];
}
