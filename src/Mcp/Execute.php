<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

final class Execute extends OperationTool
{
    protected string $name = 'execute';

    protected string $description = 'Create, update or delete saved workflows and publish compositions. Requires a current workspace revision.';

    protected bool $readOnly = false;

    protected bool $destructive = true;

    protected array $operations = [
        Operations\CreateWorkflow::class,
        Operations\UpdateWorkflow::class,
        Operations\DeleteWorkflow::class,
        Operations\PublishComposition::class,
    ];
}
