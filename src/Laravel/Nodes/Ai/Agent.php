<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Ai;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Ai\Agents;
use Maduser\Aldente\Laravel\Ai\Conversation;
use Maduser\Aldente\Laravel\Ai\Fields;
use Maduser\Aldente\UI;

final readonly class Agent implements G\NodeInterface
{
    public function __construct(private Agents $agents) {}

    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'ai_agent', name: 'AI Agent', category: 'AI',
            inputs: [new G\Input('chat', Conversation::class)],
            controls: [
                new UI\TextInput('instructions', '', maxLength: UI\TextInput::MAX_LENGTH),
                new UI\TextInput('prompt', '', connectable: true, maxLength: UI\TextInput::MAX_LENGTH),
                new UI\TextInput('fields', '{}', 'Response fields', true, 4096),
                new UI\NumberInput('tokens', 16, 16384, 1, 2048, 'Max output tokens'),
                new UI\NumberInput('steps', 1, 12, 1, 4, 'Max SDK steps'),
            ],
            outputs: [
                new G\Output('conversation', Conversation::class),
                new G\Output('text', 'string'),
                G\JsonDocument::output('result'),
                new G\Output('used', 'int', 'Tokens'),
                G\JsonDocument::output('trace'),
            ],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $turn = $this->agents->ask(
            $context->getObject('chat', Conversation::class),
            $context->getString('instructions'),
            $context->getString('prompt'),
            new Fields($context->getString('fields')),
            $context->getInt('tokens'),
            $context->getInt('steps'),
        );

        return ['conversation' => $turn->conversation, 'text' => $turn->text, 'result' => $turn->result, 'used' => $turn->tokens, 'trace' => $turn->trace];
    }
}
