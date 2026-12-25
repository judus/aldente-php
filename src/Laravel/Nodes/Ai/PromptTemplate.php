<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Ai;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Exceptions\AiRequestFailed;
use Maduser\Aldente\UI;

final readonly class PromptTemplate implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(id: 'prompt_template', name: 'Prompt Template', category: 'AI', inputs: [new G\Input('data', G\JsonDocument::class)], controls: [new UI\TextInput('template', '{{/text}}', maxLength: UI\TextInput::MAX_LENGTH)], outputs: [new G\Output('text', 'string')]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $data = $context->getObject('data', G\JsonDocument::class);
        $text = preg_replace_callback('/\{\{(\/[^{}]*|)\}\}/u', static function (array $match) use ($data): string {
            $value = $data->at($match[1]);

            return is_string($value) ? $value : G\JsonDocument::fromValue($value)->encode();
        }, $context->getString('template'));

        return ['text' => $text ?? throw new AiRequestFailed('Invalid prompt template.')];
    }
}
