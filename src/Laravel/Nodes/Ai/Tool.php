<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Ai;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Ai\CompositionTool;
use Maduser\Aldente\Laravel\Ai\Conversation;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;
use Maduser\Aldente\UI;

final readonly class Tool implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'agent_tool', name: 'Composition Tool', category: 'AI',
            inputs: [new G\Input('chat', Conversation::class)],
            controls: [
                new UI\LineInput('composition', '', 'Composition name or ID'),
                new UI\LineInput('name', 'lookup'),
                new UI\TextInput('description', '', maxLength: 1024),
            ],
            outputs: [new G\Output('conversation', Conversation::class)],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $chat = $context->getObject('chat', Conversation::class);
        $name = $context->getString('name');
        if (isset($chat->tools[$name])) {
            throw new AiRequestFailed("Duplicate tool $name.");
        }
        $tool = new CompositionTool($context->composition($context->getString('composition')), $name, $context->getString('description'));

        return ['conversation' => new Conversation($chat->budget, $chat->messages, $chat->tools + [$name => $tool], $chat->attachments)];
    }
}
