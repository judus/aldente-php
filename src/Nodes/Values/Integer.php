<?php

declare(strict_types=1);

namespace Werft\Graph\Nodes\Values;

use Werft\Graph as G;
use Werft\Graph\Validation\Signal;

final class Integer implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'integer',
            category: 'Numbers',
            controls: [new G\UI\NumberInput('value', min: -Signal::MAX_SAFE_INTEGER, max: Signal::MAX_SAFE_INTEGER, step: 1, default: 0)],
            outputs: [new G\Output('result', 'int')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['result' => $context->getInt('value')];
    }
}
