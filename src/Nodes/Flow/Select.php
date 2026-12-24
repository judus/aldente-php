<?php

declare(strict_types=1);

namespace Werft\Graph\Nodes\Flow;

use Werft\Graph as G;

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
            controls: [new G\UI\Toggle('condition', true, connectable: true)],
            outputs: [new G\Output('result', G\TypeVariable::T)],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['result' => $context->get($context->getBool('condition') ? 'ifTrue' : 'ifFalse')];
    }
}
