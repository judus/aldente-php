<?php

declare(strict_types=1);

namespace Werft\Graph\Nodes;

use Werft\Graph as G;

final class LoopSend implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(id: 'loop_send', name: 'For Each · Send', category: 'Loops',
            inputs: [new G\Input('collection', G\TypeVariable::Sequence)],
            outputs: [new G\Output('item', G\TypeVariable::T), new G\Output('index', 'int'), new G\Output('count', 'int'), new G\CollectionOutput('empty', G\TypeVariable::T, 'No yield')]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $iteration = $context->iteration() ?? throw new G\Exceptions\InvalidGraph('Send requires an iteration');

        return ['item' => $iteration->item, 'index' => $iteration->index, 'count' => $iteration->count, 'empty' => new G\ValueList([])];
    }
}
