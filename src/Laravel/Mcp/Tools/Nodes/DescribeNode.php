<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Nodes;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Graph\Catalog\Registry;
use Maduser\Aldente\Laravel\Mcp\Ability;
use Maduser\Aldente\Laravel\Mcp\AgentException;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Source\SourceStore;
use Maduser\Aldente\Laravel\Workspace\Identity;

final class DescribeNode extends AldenteTool
{
    protected string $name = 'describe_node';

    protected string $description = 'Inspect a node type, sockets, controls, layout and defaults.';

    public function schema(JsonSchema $s): array
    {
        return ['type' => $s->string()->min(1)->required()];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['type' => $s->string()->min(1)->required(), 'spec' => $s->object()->required(), 'source' => $s->string()->min(1)];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $type = $args->string('type');
        $schema = app(Registry::class)->get($type)->schema ?? throw new AgentException(
            'UNKNOWN_TYPE',
            "No installed node type $type.",
            'Use list_node_types for the exact versioned ID.',
            'nodes.lifecycle',
        );
        $result = ['type' => $type, 'spec' => $schema->spec()];
        $store = app(SourceStore::class);
        if (Ability::Source->allowed() && isset($store->sourceNames()[$type])) {
            $result['source'] = $store->sourceNames()[$type];
        }

        return $result;
    }
}
