<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Collections;

use Maduser\Aldente\Graph as G;

final class ForEachNode implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'for_each', name: 'For Each', category: 'Loops',
            inputs: [
                new G\Input('collection', G\TypeVariable::Sequence),
                new G\Input('return', G\TypeVariable::ReturnValue),
            ],
            outputs: [
                new G\Output('send', G\TypeVariable::T),
                new G\Output('index', 'int'),
                new G\Output('count', 'int'),
                new G\CollectionOutput('results', G\TypeVariable::ReturnValue),
                new G\Output('resultCount', 'int', 'Result count'),
            ],
            bottomPorts: ['send', 'index', 'count', 'return'],
        );
    }

    /** The runner publishes Results and Result count once the body finishes. */
    public function execute(G\ExecutionContextInterface $context): array
    {
        $iteration = $context->iteration() ?? throw new G\Exceptions\InvalidGraph('For Each requires an iteration');

        return ['send' => $iteration->item, 'index' => $iteration->index, 'count' => $iteration->count];
    }
}
