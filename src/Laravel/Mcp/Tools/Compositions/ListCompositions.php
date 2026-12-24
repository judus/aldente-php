<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Compositions;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Workspace\CompositionLibrary;
use Maduser\Aldente\Laravel\Workspace\Identity;
use Maduser\Aldente\Laravel\Workspace\WorkspaceStore;

final class ListCompositions extends AldenteTool
{
    protected string $name = 'list_compositions';

    protected string $description = 'Browse immutable releases in publication order. Pages of 25.';

    public function schema(JsonSchema $s): array
    {
        return ['offset' => $s->integer()->min(0)->max(2147483647)];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['items' => $s->array()->required(), 'total' => $s->integer()->min(0)->max(2147483647)->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $state = app(WorkspaceStore::class)->read($actor->owner);
        $space = $state['workspace'];
        $all = $space->releases ?? [];
        $items = [];
        $library = app(CompositionLibrary::class);
        foreach (array_slice($all, $args->number('offset'), 25) as $release) {
            $items[] = $library->describe($release);
        }

        return ['items' => $items, 'total' => count($all)];
    }
}
