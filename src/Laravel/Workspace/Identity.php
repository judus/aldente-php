<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Workspace;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;

final readonly class Identity
{
    public string $owner;

    public string $actor;

    public function __construct(Authenticatable $user)
    {
        $key = $user->getAuthIdentifier();
        if (! is_string($key) && ! is_int($key)) {
            throw new AuthorizationException;
        }
        $this->actor = (string) $key;
        $this->owner = hash('sha256', $user::class."\0".$this->actor);
    }

    public static function current(): self
    {
        return new self(auth()->guard()->user() ?? throw new AuthorizationException);
    }
}
