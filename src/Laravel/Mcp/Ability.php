<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp;

use Illuminate\Support\Facades\Gate;
use Maduser\Aldente\Laravel\Source\SourceStore;

enum Ability: string
{
    case Read = 'aldente.mcp';
    case Write = 'aldente.mcpWrite';
    case Run = 'aldente.mcpRun';
    case Source = 'aldente.mcpSource';
    case Delete = 'aldente.mcpDelete';

    public function tokenScope(): string
    {
        return str_replace('.', ':', $this->value);
    }

    public function allowed(): bool
    {
        return Gate::allows($this)
            && ($this !== self::Source || app(SourceStore::class)->canEdit());
    }
}
