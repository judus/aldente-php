<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Nodes;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Graph\Catalog\Registry;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Workspace\Identity;

final class ListNodeTypes extends AldenteTool
{
    protected string $name = 'list_node_types';

    protected string $description = 'Search installed types by ID, title or category. Pages of 25.';

    public function schema(JsonSchema $s): array
    {
        return ['filter' => $s->string()->min(1), 'offset' => $s->integer()->min(0)->max(2147483647)];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['items' => $s->array()->required(), 'total' => $s->integer()->min(0)->max(2147483647)->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $items = [];
        foreach (app(Registry::class)->catalog() as $type => $spec) {
            $row = ['type' => $type, 'title' => $spec['title'], 'category' => $spec['category']];
            if (! is_string($spec['title']) || ! is_string($spec['category'])) {
                throw new \LogicException;
            }
            if (mb_stripos($type.' '.$spec['title'].' '.$spec['category'], $args->optional('filter') ?? '') !== false) {
                $items[] = $row;
            }
        }

        return ['items' => array_slice($items, $args->number('offset'), 25), 'total' => count($items)];
    }
}
