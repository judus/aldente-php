<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

use Illuminate\Support\Facades\Gate;
use Werft\Laravel\Source\SourceStore;

enum Ability: string
{
    case Read = 'werft.mcp';
    case Write = 'werft.mcpWrite';
    case Run = 'werft.mcpRun';
    case Source = 'werft.mcpSource';
    case Delete = 'werft.mcpDelete';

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
