<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Collections;

use Maduser\Aldente\Graph as G;

final class LoopBreak implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(id: 'loop_break', name: 'Break', category: 'Loops',
            inputs: [new G\Input('trigger', G\TypeVariable::T)]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return [];
    }
}
