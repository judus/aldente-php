<?php

declare(strict_types=1);

namespace Werft\Graph\Nodes\Json;

use Werft\Graph as G;

final class JsonDecode implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'json_decode', name: 'JSON Decode', category: 'Data',
            controls: [new G\UI\TextInput('json', '{"name":"Werft"}', 'JSON', connectable: true, maxLength: G\UI\TextInput::MAX_LENGTH)],
            outputs: [G\JsonDocument::output('document')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['document' => G\JsonDocument::parse($context->getString('json'))];
    }
}
