<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Json;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\UI;

final class JsonExtract implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'json_extract', name: 'JSON Extract', category: 'Data',
            inputs: [new G\Input('document', G\JsonDocument::class)],
            controls: [new UI\LineInput('pointer', '/name', 'JSON pointer', maxLength: 1024)],
            outputs: [new G\Output('text', 'string'), G\JsonDocument::output('value')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $document = $context->getObject('document', G\JsonDocument::class);
        $value = $document->at($context->getString('pointer'));
        $part = G\JsonDocument::fromValue($value);

        return ['text' => is_string($value) ? $value : $part->encode(), 'value' => $part];
    }
}
