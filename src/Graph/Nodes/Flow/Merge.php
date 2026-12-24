<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Flow;

use Maduser\Aldente\Graph as G;

final class Merge implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'merge', category: 'Flow',
            outputs: [new G\Output('result', G\TypeVariable::T)],
            inputPolicy: G\InputPolicy::Any,
            routing: G\Routing::Inputs,
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $values = $context->values();
        if (count($values) !== 1) {
            throw new \DomainException('Merge requires exactly one active input');
        }

        return ['result' => array_values($values)[0]];
    }
}
