<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Ai;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Ai\EmbeddingIndex;
use Maduser\Aldente\UI;

final readonly class SemanticSearch implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'semantic_search', name: 'Semantic Search', category: 'AI',
            inputs: [new G\Input('index', EmbeddingIndex::class)],
            controls: [new UI\NumberInput('limit', 1, 128, 1, 5)],
            outputs: [G\JsonDocument::output('matches')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['matches' => G\JsonDocument::fromValue($context->getObject('index', EmbeddingIndex::class)->nearest($context->getInt('limit')))];
    }
}
