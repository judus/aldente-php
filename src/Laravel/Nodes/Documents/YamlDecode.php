<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Documents;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Documents\Sources;
use Symfony\Component\Yaml\Yaml;

final readonly class YamlDecode implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'yaml_decode', name: 'YAML Decode', category: 'Documents',
            inputs: [new G\Input('yaml', 'string')],
            outputs: [G\JsonDocument::output('document')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return [
            'document' => G\JsonDocument::fromValue(Yaml::parse(Sources::text($context->getString('yaml')), Yaml::PARSE_OBJECT_FOR_MAP | Yaml::PARSE_EXCEPTION_ON_INVALID_TYPE)),
        ];
    }
}
