<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Flow;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\UI;

final class ValueMap implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'map', name: 'Map', category: 'Flow',
            controls: [new UI\TextInput('key', 'a', connectable: true), new UI\TextInput('fallback', 'Unknown')],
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
