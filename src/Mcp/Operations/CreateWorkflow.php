<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp\Operations;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Werft\Laravel\Mcp\Ability;
use Werft\Laravel\Mcp\Arguments;
use Werft\Laravel\Mcp\Operation;
use Werft\Laravel\Workspace\Identity;
use Werft\Laravel\Workspace\WorkflowLibrary;

final class CreateWorkflow extends Operation
{
    protected string $name = 'create_workflow';

    protected string $description = 'Save a complete new graph. Omit revision only for an empty workspace.';

    protected array $abilities = [Ability::Write];

    public function inputs(JsonSchema $s): array
    {
        return [
            'name' => $s->string()->min(1)->max(80)->required(),
            'document' => $s->object()->required(),
            'revision' => $s->string()->format('uuid'),
        ];
    }

    public function outputs(JsonSchema $s): array
    {
        return ['id' => $s->string()->format('uuid')->required(), 'revision' => $s->string()->format('uuid')->required()];
    }

    public function execute(Arguments $args, Identity $actor): array
    {
        return app(WorkflowLibrary::class)->create(
            $actor->owner,
            $args->optional('revision'),
            $args->string('name'),
            $args->object('document'),
        );
    }
}
