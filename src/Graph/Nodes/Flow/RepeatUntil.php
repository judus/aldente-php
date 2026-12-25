<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Flow;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\UI;

final readonly class RepeatUntil implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'repeat_until', name: 'Repeat Until', category: 'Flow',
            inputs: [new G\Input('initial', G\TypeVariable::T)],
            controls: [
                new UI\LineInput('composition', '', 'Composition name or ID'),
                new UI\NumberInput('limit', 1, 100, 1, 5, 'Maximum passes'),
            ],
            outputs: [
                new G\Output('result', G\TypeVariable::T),
                new G\Output('iterations', 'int'),
                G\JsonDocument::output('trace'),
            ],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $body = $context->composition($context->getString('composition'));
        $inputs = $body->plan->inputs;
        $outputs = $body->plan->outputs;
        $type = $inputs['state']->type ?? null;
        if (! $type || ($outputs['next']->type ?? null) !== $type || ($outputs['done']->type ?? null) !== 'bool'
        || isset($inputs['iteration']) && $inputs['iteration']->type !== 'int'
        || isset($outputs['report']) && $outputs['report']->type !== 'string'
        || array_diff(array_keys($inputs), ['state', 'iteration']) || array_diff(array_keys($outputs), ['next', 'done', 'report'])) {
            throw new G\Exceptions\InvalidGraph('Repeat Until requires state → next of the same type and done (bool). Optional iteration (int) and report (string).');
        }
        $state = $context->get('initial');
        $history = [];
        for ($i = 1; $i <= $context->getInt('limit'); $i++) {
            $args = ['state' => $state];
            if (isset($inputs['iteration'])) {
                $args['iteration'] = $i;
            }
            $pass = $body->call($args);
            $state = $pass['next'];
            $history[] = ['iteration' => $i, 'done' => $pass['done'], 'report' => $pass['report'] ?? null];
            if ($pass['done'] === true) {
                return ['result' => $state, 'iterations' => $i, 'trace' => G\JsonDocument::fromValue($history)];
            }
        }
        throw new G\Exceptions\WorkflowFailed('Repeat Until reached the pass limit without approval. No result was released.');
    }
}
