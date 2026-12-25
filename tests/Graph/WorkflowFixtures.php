<?php

declare(strict_types=1);

trait WorkflowFixtures
{
    /** @param array<string, bool|int|float|string> $values */
    private function block(string $id, string $type, array $values = []): stdClass
    {
        return (object) ['id' => $id, 'type' => $type, 'position' => (object) ['x' => 0, 'y' => 0], 'values' => (object) $values];
    }

    private function wire(string $from, string $to, string $input = 'text', string $output = 'result'): stdClass
    {
        return (object) ['from' => (object) ['node' => $from, 'port' => $output], 'to' => (object) ['node' => $to, 'port' => $input]];
    }

    /**
     * @param  list<stdClass>  $nodes
     * @param  list<stdClass>  $cables
     * @param  list<object>  $definitions
     * @param  list<object>  $outputs
     * @return object{definitions:list<object>,root:object{nodes:list<stdClass>,cables:list<stdClass>}&stdClass,interface:object{inputs:list<object>,parameters:list<object>,outputs:list<object>}&stdClass}&stdClass
     */
    private function doc(array $nodes, array $cables = [], array $definitions = [], array $outputs = []): stdClass
    {
        return (object) ['format' => 1, 'root' => (object) compact('nodes', 'cables'), 'definitions' => $definitions, 'interface' => (object) ['inputs' => [], 'parameters' => [], 'outputs' => $outputs]];
    }

    private function binding(string $id, string $node, string $port): object
    {
        return (object) ['id' => $id, 'target' => (object) compact('node', 'port')];
    }

    /**
     * @param  list<object>  $outputs
     * @param  list<object>  $parameters
     * @return object{graph:stdClass}&stdClass
     */
    private function composition(string $id, object $node, array $outputs, array $parameters = []): stdClass
    {
        return (object) [
            'id' => $id, 'name' => ucfirst($id), 'inputs' => [],
            'outputs' => $outputs, 'parameters' => $parameters,
            'graph' => (object) ['nodes' => [$node], 'cables' => []],
        ];
    }
}
