<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Flow;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\UI;

final class Compare implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'compare', category: 'Flow',
            inputs: [new G\Input('left', G\TypeVariable::T), new G\Input('right', G\TypeVariable::T)],
            controls: [new UI\Dropdown('operator', [
                'eq' => 'Equal', 'ne' => 'Not equal', 'lt' => 'Less than', 'le' => 'At most', 'gt' => 'Greater than', 'ge' => 'At least',
            ], 'eq')],
            outputs: [new G\Output('result', 'bool')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $left = $context->get('left');
        $right = $context->get('right');
        $operator = $context->getString('operator');
        if ($operator === 'eq' || $operator === 'ne') {
            return ['result' => $operator === 'eq' ? $left === $right : $left !== $right];
        }
        if (is_object($left) || is_object($right) || is_bool($left) || is_bool($right)) {
            throw new \DomainException('Ordering requires numbers or strings');
        }
        $order = is_string($left) && is_string($right) ? strcmp($left, $right) : $left <=> $right;

        return ['result' => match ($operator) {
            'lt' => $order < 0,
            'le' => $order <= 0,
            'gt' => $order > 0,
            'ge' => $order >= 0,
            default => throw new G\Exceptions\InvalidContextAccess($context->nodeId(), 'operator', 'Unknown comparison'),
        }];
    }
}
