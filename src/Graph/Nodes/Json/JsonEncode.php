<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Json;

use JsonSerializable;
use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Graph\Exceptions\InvalidJson;
use Maduser\Aldente\UI;

final class JsonEncode implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'json_encode', name: 'JSON Encode', category: 'Data',
            inputs: [new G\Input('value', G\TypeVariable::T)],
            controls: [new UI\Toggle('pretty', false, 'Pretty print')],
            outputs: [new G\Output('json', 'string', 'JSON')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $value = $context->get('value');
        $document = $value instanceof G\JsonDocument ? $value : G\JsonDocument::fromValue(self::serializable($value));

        return ['json' => $document->encode($context->getBool('pretty'))];
    }

    private static function serializable(string|int|float|bool|object $value): mixed
    {
        if ($value instanceof G\ValueList) {
            return array_map(self::serializable(...), $value->items);
        }
        if (is_object($value) && ! $value instanceof JsonSerializable) {
            throw new InvalidJson('Object outputs must implement JsonSerializable to define which fields may be exported.');
        }

        return $value;
    }
}
