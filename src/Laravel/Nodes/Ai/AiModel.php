<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Ai;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Ai\Model;
use Maduser\Aldente\Laravel\Services\Profiles;

final readonly class AiModel implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'ai_model', name: 'AI Model', category: 'AI',
            controls: [Profiles::Ai->dropdown('service')],
            outputs: [new G\Output('model', Model::class)],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['model' => new Model($context->getString('service'))];
    }
}
