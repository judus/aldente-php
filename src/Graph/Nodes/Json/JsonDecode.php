<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Json;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\UI;

final class JsonDecode implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'json_decode', name: 'JSON Decode', category: 'Data',
            controls: [new UI\TextInput('json', '{"name":"AlDente"}', 'JSON', connectable: true, maxLength: UI\TextInput::MAX_LENGTH)],
            outputs: [G\JsonDocument::output('document')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['document' => G\JsonDocument::parse($context->getString('json'))];
    }
}
