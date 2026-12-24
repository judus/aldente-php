<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Flow;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\UI;

final class SwitchCase implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'switch', name: 'Switch', category: 'Flow',
            inputs: [new G\Input('value', G\TypeVariable::T)],
            controls: [new UI\TextInput('selector', 'a', connectable: true)],
            outputs: [new G\ConditionalOutput('default', G\TypeVariable::T, group: 'case')],
            routing: G\Routing::Cases,
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $selector = $context->getString('selector');
        foreach ($context->routes() as $case) {
            if ($case->value === $selector) {
                return [$case->id => $context->get('value')];
            }
        }

        return ['default' => $context->get('value')];
    }
}
