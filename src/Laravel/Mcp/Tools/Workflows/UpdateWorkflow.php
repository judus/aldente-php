<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Workflows;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\Ability;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Workspace\Identity;
use Maduser\Aldente\Laravel\Workspace\WorkflowLibrary;

final class UpdateWorkflow extends AldenteTool
{
    protected string $name = 'update_workflow';

    protected string $description = 'Replace the complete saved graph and optionally rename it. Preserve all untouched nodes.';

    protected array $abilities = [Ability::Write];

    protected bool $readOnly = false;

    protected bool $destructive = true;

    public function schema(JsonSchema $s): array
    {
        return [
            'id' => $s->string()->format('uuid')->required(),
            'revision' => $s->string()->format('uuid')->required(),
            'name' => $s->string()->min(1)->max(80),
            'document' => $s->object()->required(),
        ];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['revision' => $s->string()->format('uuid')->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        return ['revision' => app(WorkflowLibrary::class)->update(
            $actor->owner,
            $args->string('revision'),
            $args->string('id'),
            $args->optional('name'),
            $args->object('document'),
        )];
    }
}
