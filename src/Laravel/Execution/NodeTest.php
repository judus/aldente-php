<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Execution;

use Maduser\Aldente\Graph\NodeSchema;
use stdClass;

final class NodeTest
{
    public static function document(NodeSchema $schema): stdClass
    {
        $interface = new stdClass;
        foreach (['inputs' => array_diff_key($schema->inputs, $schema->controls), 'parameters' => $schema->controls, 'outputs' => $schema->outputs] as $side => $ports) {
            $interface->$side = array_map(static fn (string $id) => (object) ['id' => $id, 'target' => (object) ['node' => 'subject', 'port' => $id]], array_keys($ports));
        }
        $node = (object) ['id' => 'subject', 'type' => $schema->type, 'position' => (object) ['x' => 0, 'y' => 0], 'values' => new stdClass];

        return (object) ['format' => 1, 'definitions' => [], 'root' => (object) ['nodes' => [$node], 'cables' => []], 'interface' => $interface];
    }
}
