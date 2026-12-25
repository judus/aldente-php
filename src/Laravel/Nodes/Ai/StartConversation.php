<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Ai;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Ai\Budget;
use Maduser\Aldente\Laravel\Ai\Conversation;
use Maduser\Aldente\Laravel\Ai\Model;
use Maduser\Aldente\UI;

final readonly class StartConversation implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'conversation', name: 'Conversation', category: 'AI',
            inputs: [new G\Input('model', Model::class)],
            controls: [
                new UI\NumberInput('tokens', 100, 2000000, 1, 64000, 'Total token budget'),
                new UI\NumberInput('cost', 0, 100000000, 1, 0, 'Micro-USD limit · 0 off'),
            ],
            outputs: [new G\Output('conversation', Conversation::class)],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return [
            'conversation' => new Conversation(new Budget($context->getObject('model', Model::class), $context->getInt('tokens'), $context->getInt('cost'), $context->checkpoint(...))),
        ];
    }
}
