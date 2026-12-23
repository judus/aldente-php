<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

final class Run extends ToolGroup
{
    protected string $name = 'run';

    protected string $description = 'Queue a saved workflow or control a live run. May cause external side effects.';

    protected bool $readOnly = false;

    protected bool $destructive = true;

    protected array $tools = [
        Tools\RunWorkflow::class,
        Tools\ControlRun::class,
    ];
}
