<?php

declare(strict_types=1);

namespace Werft\Laravel\Nodes;

use Werft\Graph as G;
use Werft\Laravel\Services\OpenAiResponses;
use Werft\Laravel\Services\Profiles;

final readonly class AiRequest implements G\NodeInterface
{
    public function __construct(private OpenAiResponses $client) {}

    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'ai_request', name: 'AI Request', category: 'AI',
            controls: [
                Profiles::Ai->dropdown('service'),
                new G\UI\TextInput('instructions', '', maxLength: G\UI\TextInput::MAX_LENGTH),
                new G\UI\TextInput('prompt', '', connectable: true, maxLength: G\UI\TextInput::MAX_LENGTH),
                new G\UI\NumberInput('maxTokens', 16, 8192, 1, 1024, 'Max output tokens'),
            ],
            outputs: [new G\Output('text', 'string'), new G\Output('tokens', 'int', 'Total tokens')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return $this->client->request(
            $context->getString('service'),
            $context->getString('instructions'),
            $context->getString('prompt'),
            $context->getInt('maxTokens'),
        );
    }
}
