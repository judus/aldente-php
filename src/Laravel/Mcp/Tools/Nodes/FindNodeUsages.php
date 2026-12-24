<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Nodes;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Source\NodeUsage;
use Maduser\Aldente\Laravel\Workspace\Identity;
use Maduser\Aldente\Laravel\Workspace\WorkspaceStore;

final class FindNodeUsages extends AldenteTool
{
    protected string $name = 'find_node_usages';

    protected string $description = 'Find references to a type in your workflows, drafts and releases.';

    public function schema(JsonSchema $s): array
    {
        return ['type' => $s->string()->min(1)->required(), 'offset' => $s->integer()->min(0)->max(2147483647)];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['items' => $s->array()->required(), 'total' => $s->integer()->min(0)->max(2147483647)->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $workspace = app(WorkspaceStore::class)->read($actor->owner)['workspace'];
        $items = $workspace ? iterator_to_array(app(NodeUsage::class)->references($workspace, $args->string('type')), false) : [];

        return ['items' => array_slice($items, $args->number('offset'), 25), 'total' => count($items)];
    }
}
