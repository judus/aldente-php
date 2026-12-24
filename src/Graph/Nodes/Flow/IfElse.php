<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Flow;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\UI;

final class IfElse implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'if_else', name: 'If / Else', category: 'Flow',
            inputs: [new G\Input('value', G\TypeVariable::T)],
            controls: [new UI\Toggle('condition', true, connectable: true)],
            outputs: [
                new G\ConditionalOutput('true', G\TypeVariable::T, group: 'choice'),
                new G\ConditionalOutput('false', G\TypeVariable::T, group: 'choice'),
            ],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return [$context->getBool('condition') ? 'true' : 'false' => $context->get('value')];
    }
}
