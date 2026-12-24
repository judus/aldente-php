<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Workflows;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\AgentException;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Workspace\Identity;
use Maduser\Aldente\Laravel\Workspace\WorkflowLibrary;
use Maduser\Aldente\Laravel\Workspace\WorkspaceStore;

final class ReadWorkflow extends AldenteTool
{
    protected string $name = 'read_workflow';

    protected string $description = 'Return the saved workflow or its open draft and the workspace revision.';

    public function schema(JsonSchema $s): array
    {
        return ['id' => $s->string()->format('uuid')->required(), 'version' => $s->string()->enum(['saved', 'draft'])];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return [
            'id' => $s->string()->format('uuid')->required(),
            'name' => $s->string()->min(1)->required(),
            'revision' => $s->string()->format('uuid')->required(),
            'document' => $s->object()->required(),
            'hasDraft' => $s->boolean()->required(),
        ];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $state = app(WorkspaceStore::class)->read($actor->owner);
        $space = $state['workspace'];
        $file = app(WorkflowLibrary::class)->file($space, $args->string('id'));
        $document = $args->optional('version') === 'draft' ? $file->draft : $file->saved;
        if (! $document) {
            throw new AgentException(
                'VERSION_UNAVAILABLE',
                'This version is absent.',
                'Check saved and draft flags in list_workflows.',
                'workflows.editing',
            );
        }

        return [
            'id' => $file->id,
            'name' => $file->name,
            'revision' => $state['revision'],
            'document' => $document,
            'hasDraft' => $file->draft !== null,
        ];
    }
}
