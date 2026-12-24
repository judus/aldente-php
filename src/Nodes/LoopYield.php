<?php

declare(strict_types=1);

namespace Werft\Graph\Nodes;

use Werft\Graph as G;

final class LoopYield implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(id: 'loop_yield', name: 'Yield', category: 'Loops',
            inputs: [new G\Input('value', G\TypeVariable::T)],
            outputs: [new G\CollectionOutput('batch', G\TypeVariable::T, 'Yielded')]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['batch' => new G\ValueList([$context->get('value')])];
    }
}
