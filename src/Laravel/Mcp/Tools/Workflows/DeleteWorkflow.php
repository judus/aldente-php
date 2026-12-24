<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Workflows;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\Ability;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Workspace\Identity;
use Maduser\Aldente\Laravel\Workspace\WorkflowLibrary;

final class DeleteWorkflow extends AldenteTool
{
    protected string $name = 'delete_workflow';

    protected string $description = 'Delete a saved workflow and close its tab. Reject open drafts.';

    protected array $abilities = [Ability::Write, Ability::Delete];

    protected bool $readOnly = false;

    protected bool $destructive = true;

    public function schema(JsonSchema $s): array
    {
        return ['id' => $s->string()->format('uuid')->required(), 'revision' => $s->string()->format('uuid')->required()];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['revision' => $s->string()->format('uuid')->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        return ['revision' => app(WorkflowLibrary::class)->delete($actor->owner, $args->string('revision'), $args->string('id'))];
    }
}
