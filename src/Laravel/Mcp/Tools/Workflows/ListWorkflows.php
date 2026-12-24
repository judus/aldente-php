<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Workflows;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Workspace\Identity;
use Maduser\Aldente\Laravel\Workspace\WorkspaceStore;

final class ListWorkflows extends AldenteTool
{
    protected string $name = 'list_workflows';

    protected string $description = 'List workflow metadata and the current workspace revision. Pages of 25.';

    public function schema(JsonSchema $s): array
    {
        return ['offset' => $s->integer()->min(0)->max(2147483647)];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return [
            'items' => $s->array()->required(),
            'total' => $s->integer()->min(0)->max(2147483647)->required(),
            'revision' => $s->string()->nullable()->required(),
        ];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $state = app(WorkspaceStore::class)->read($actor->owner);
        $space = $state['workspace'];
        $files = $space->files ?? [];
        $items = [];
        foreach (array_slice($files, $args->number('offset'), 25) as $f) {
            $items[] = ['id' => $f->id, 'name' => $f->name, 'favorite' => $f->favorite, 'modified' => $f->modified, 'saved' => $f->saved !== null, 'draft' => $f->draft !== null];
        }

        return ['revision' => $state['revision'], 'items' => $items, 'total' => count($files)];
    }
}
