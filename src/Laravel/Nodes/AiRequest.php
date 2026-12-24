<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Services\OpenAiResponses;
use Maduser\Aldente\Laravel\Services\Profiles;
use Maduser\Aldente\UI;

final readonly class AiRequest implements G\NodeInterface
{
    public function __construct(private OpenAiResponses $client) {}

    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'ai_request', name: 'AI Request', category: 'AI',
            controls: [
                Profiles::Ai->dropdown('service'),
                new UI\TextInput('instructions', '', maxLength: UI\TextInput::MAX_LENGTH),
                new UI\TextInput('prompt', '', connectable: true, maxLength: UI\TextInput::MAX_LENGTH),
                new UI\NumberInput('maxTokens', 16, 8192, 1, 1024, 'Max output tokens'),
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
