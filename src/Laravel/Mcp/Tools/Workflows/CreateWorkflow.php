<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Workflows;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\Ability;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Workspace\Identity;
use Maduser\Aldente\Laravel\Workspace\WorkflowLibrary;

final class CreateWorkflow extends AldenteTool
{
    protected string $name = 'create_workflow';

    protected string $description = 'Save a complete new graph. Omit revision only for an empty workspace.';

    protected array $abilities = [Ability::Write];

    protected bool $readOnly = false;

    public function schema(JsonSchema $s): array
    {
        return [
            'name' => $s->string()->min(1)->max(80)->required(),
            'document' => $s->object()->required(),
            'revision' => $s->string()->format('uuid'),
        ];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['id' => $s->string()->format('uuid')->required(), 'revision' => $s->string()->format('uuid')->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        return app(WorkflowLibrary::class)->create(
            $actor->owner,
            $args->optional('revision'),
            $args->string('name'),
            $args->object('document'),
        );
    }
}
