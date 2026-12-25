<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Ai;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Ai\Conversation;
use Maduser\Aldente\Laravel\Documents\Attachments;

final readonly class Attach implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'ai_vision', name: 'AI Vision · Attach', category: 'AI',
            inputs: [new G\Input('chat', Conversation::class), new G\Input('documents', Attachments::class)],
            outputs: [new G\Output('conversation', Conversation::class)],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['conversation' => $context->getObject('chat', Conversation::class)->attach($context->getObject('documents', Attachments::class))];
    }
}
