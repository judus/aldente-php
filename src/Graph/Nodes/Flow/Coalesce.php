<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Flow;

use Maduser\Aldente\Graph as G;

final class Coalesce implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'coalesce', category: 'Flow',
            outputs: [new G\Output('result', G\TypeVariable::T)],
            inputPolicy: G\InputPolicy::Any,
            routing: G\Routing::Inputs,
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['result' => array_values($context->values())[0]];
    }
}
