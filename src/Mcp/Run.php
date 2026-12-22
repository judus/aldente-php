<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

final class Run extends OperationTool
{
    protected string $name = 'run';

    protected string $description = 'Queue a saved workflow or control a live run. May cause external side effects.';

    protected bool $readOnly = false;

    protected bool $destructive = true;

    protected array $operations = [
        Operations\RunWorkflow::class,
        Operations\ControlRun::class,
    ];
}
