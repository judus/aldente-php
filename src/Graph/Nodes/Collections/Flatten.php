<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Collections;

use Maduser\Aldente\Graph as G;

/** Remove exactly one collection boundary, preserving order and object identity. */
final class Flatten implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(id: 'flatten', category: 'Loops',
            inputs: [new G\Input('collection', G\TypeVariable::Nested)],
            outputs: [new G\CollectionOutput('results', G\TypeVariable::T), new G\Output('count', 'int')]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $results = [];
        foreach ($context->getObject('collection', G\ValueList::class)->items as $list) {
            if (! $list instanceof G\ValueList) {
                throw new G\Exceptions\InvalidGraph('Flatten requires a collection of collections');
            }
            if (count($results) + count($list->items) > 100000) {
                throw new G\Exceptions\OutputLimitExceeded($context->nodeId(), 'results');
            }
            foreach ($list->items as $item) {
                $results[] = $item;
            }
        }

        return ['results' => new G\ValueList($results), 'count' => count($results)];
    }
}
