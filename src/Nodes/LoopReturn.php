<?php

declare(strict_types=1);

namespace Werft\Graph\Nodes;

use Werft\Graph as G;

final class LoopReturn implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(id: 'loop_return', name: 'Return', category: 'Loops',
            inputs: [new G\CollectionInput('batch', G\TypeVariable::T, 'Yielded')],
            outputs: [new G\CollectionOutput('results', G\TypeVariable::T), new G\Output('count', 'int', 'Result count')]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $results = $context->getObject('batch', G\ValueList::class);

        return ['results' => $results, 'count' => count($results->items)];
    }
}
