<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

final class Execute extends ToolGroup
{
    protected string $name = 'execute';

    protected string $description = 'Create, update or delete saved workflows and publish compositions. Requires a current workspace revision.';

    protected bool $readOnly = false;

    protected bool $destructive = true;

    protected array $tools = [
        Tools\CreateWorkflow::class,
        Tools\UpdateWorkflow::class,
        Tools\DeleteWorkflow::class,
        Tools\PublishComposition::class,
    ];
}
