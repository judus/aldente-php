<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Documents;

use Maduser\Aldente\Graph as G;
use Symfony\Component\Yaml\Yaml;

final readonly class YamlEncode implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'yaml_encode', name: 'YAML Encode', category: 'Documents',
            inputs: [new G\Input('document', G\JsonDocument::class)],
            outputs: [new G\Output('yaml', 'string')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return [
            'yaml' => Yaml::dump($context->getObject('document', G\JsonDocument::class)->jsonSerialize(), 64, 2, Yaml::DUMP_OBJECT_AS_MAP | Yaml::DUMP_EXCEPTION_ON_INVALID_TYPE),
        ];
    }
}
