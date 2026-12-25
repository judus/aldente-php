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
        return G\NodeSchema::create(
            id: 'prompt_template', name: 'Prompt Template', category: 'AI',
            inputs: [new G\Input('data', G\JsonDocument::class)],
            controls: [new UI\TextInput('template', '{{/text}}', maxLength: UI\TextInput::MAX_LENGTH)],
            outputs: [new G\Output('text', 'string')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $data = $context->getObject('data', G\JsonDocument::class);
        $template = $context->getString('template');
        if (preg_match('/\{\{(?!\/[^{}]*\}\}|\}\})/u', $template)) {
            throw new AiRequestFailed('Use JSON pointers like {{/text}} or {{}} for the entire document.');
        }
        $remaining = UI\TextInput::MAX_LENGTH;
        $text = preg_replace_callback('/\{\{(\/[^{}]*|)\}\}/u', static function (array $match) use ($data, &$remaining): string {
            $value = $data->at($match[1]);

            $part = is_string($value) ? $value : G\JsonDocument::fromValue($value)->encode();
            if (($remaining -= mb_strlen($part)) < 0) {
                throw new AiRequestFailed('Expanded prompt exceeds 65536 characters.');
            }

            return $part;
        }, $template);
        if ($text !== null && G\Validation\TextLength::utf16($text) > UI\TextInput::MAX_LENGTH) {
            throw new AiRequestFailed('Expanded prompt exceeds 65536 characters.');
        }

        return ['text' => $text ?? throw new AiRequestFailed('Invalid prompt template.')];
    }
}
