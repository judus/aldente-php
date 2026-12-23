<?php

declare(strict_types=1);

namespace Werft\Studio;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\Contracts\HasAbilities;
use Laravel\Sanctum\HasApiTokens;

final class User extends Authenticatable
{
    /** @use HasApiTokens<HasAbilities> */
    use HasApiTokens;

    public const MCP_ABILITIES = [
        'read' => 'mcp',
        'write' => 'mcpWrite',
        'run' => 'mcpRun',
        'source' => 'mcpSource',
        'delete' => 'mcpDelete',
    ];

    protected $hidden = ['password', 'remember_token'];
}
