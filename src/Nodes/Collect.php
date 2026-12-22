<?php

declare(strict_types=1);

namespace Werft\Graph\Nodes;

use Werft\Graph as G;

final class Collect implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'collect', category: 'Flow',
            outputs: [new G\Output('result', G\ValueList::class, preview: static fn (G\ValueList $list): string => count($list->items).' items'), new G\Output('count', 'int')],
            inputPolicy: G\InputPolicy::Any,
            routing: G\Routing::Inputs,
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $items = array_values($context->values());

        return ['result' => new G\ValueList($items), 'count' => count($items)];
    }
}
