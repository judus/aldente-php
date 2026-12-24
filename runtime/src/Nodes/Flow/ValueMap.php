<?php

declare(strict_types=1);

namespace Werft\Graph\Nodes\Flow;

use Werft\Graph as G;

final class ValueMap implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'map', name: 'Map', category: 'Flow',
            controls: [new G\UI\TextInput('key', 'a', connectable: true), new G\UI\TextInput('fallback', 'Unknown')],
            outputs: [new G\Output('result', 'string')],
            routing: G\Routing::Map,
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $key = $context->getString('key');
        foreach ($context->routes() as $row) {
            if ($row->label === $key) {
                return ['result' => $row->value];
            }
        }

        return ['result' => $context->getString('fallback')];
    }
}
