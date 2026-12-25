<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Ai;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Ai\Fields;
use Maduser\Aldente\UI;

final readonly class StructuredOutput implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'structured_output', name: 'Structured Output', category: 'AI',
            controls: [new UI\TextInput('schema', '{"answer":"string"}', 'Required fields', maxLength: 4096)],
            outputs: [new G\Output('fields', 'string')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $schema = $context->getString('schema');
        new Fields($schema);

        return ['fields' => $schema];
    }
}
