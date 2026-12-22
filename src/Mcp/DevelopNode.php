<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

final class DevelopNode extends OperationTool
{
    protected string $name = 'develop_node';

    protected string $description = 'Validate, install, edit, test or delete trusted PHP classes. Runs host code, including during validation.';

    protected bool $readOnly = false;

    protected bool $destructive = true;

    protected array $operations = [
        Operations\ValidateNodeSource::class,
        Operations\CreateNode::class,
        Operations\UpdateNode::class,
        Operations\TestNode::class,
        Operations\DeleteNode::class,
    ];
}
