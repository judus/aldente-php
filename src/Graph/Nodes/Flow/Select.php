<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Flow;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\UI;

final class Select implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'select', category: 'Flow',
            inputs: [
                new G\Input('ifTrue', G\TypeVariable::T, 'If true'),
                new G\Input('ifFalse', G\TypeVariable::T, 'If false'),
            ],
            controls: [new UI\Toggle('condition', true, connectable: true)],
            outputs: [new G\Output('result', G\TypeVariable::T)],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['result' => $context->get($context->getBool('condition') ? 'ifTrue' : 'ifFalse')];
    }
}
