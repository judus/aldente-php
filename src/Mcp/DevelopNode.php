<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

final class DevelopNode extends ToolGroup
{
    protected string $name = 'develop_node';

    protected string $description = 'Validate, install, edit, test or delete trusted PHP classes. Runs host code, including during validation.';

    protected bool $readOnly = false;

    protected bool $destructive = true;

    protected array $tools = [
        Tools\ValidateNodeSource::class,
        Tools\CreateNode::class,
        Tools\UpdateNode::class,
        Tools\TestNode::class,
        Tools\DeleteNode::class,
    ];
}
