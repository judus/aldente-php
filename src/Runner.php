<?php

declare(strict_types=1);

namespace Werft\Graph;

use Closure;

final readonly class Runner
{
    /** @param Closure(string):NodeInterface $resolve */
    public function __construct(private Compiler $compiler, private Closure $resolve) {}

    /** @return list<array{id:string,title:string,value:string|int|bool|float}> */
    public function run(mixed $doc): array
    {
        $steps = $this->compiler->compile($doc);
        $used = [];
        foreach ($steps as $id => $step) {
            foreach ($step->operation->inputs as $port => $_) {
                $source = $step->sources[$port] ?? null;
                if ($source) {
                    $used[$source->id][$source->key] = true;
                } elseif (! isset($step->values[$port])) {
                    throw new InvalidGraph("Connect $id / $port before running.");
                }
            }
        }
        $results = $cache = [];
        $remaining = 4194304;
        foreach ($steps as $id => $step) {
            $result = $this->evaluate((string) $id, $steps, $cache, $remaining);
            $op = $step->operation;
            foreach ($op->outputs as $key => $port) {
                if (isset($used[$id][$key])) {
                    continue;
                }
                $value = $result->previews()[$key] ?? $result->values()[$key];
                $results[] = ['id' => $id.'/'.$key, 'title' => $op->schema->name().' · '.$port->label, 'value' => is_object($value) ? $port->type : $value];
            }
        }

        return $results;
    }

    /** @param array<string,Step> $steps
     * @param array<string,NodeResultInterface> $cache */
    private function evaluate(string $id, array $steps, array &$cache, int &$remaining): NodeResultInterface
    {
        if (isset($cache[$id])) {
            return $cache[$id];
        }
        $step = $steps[$id];
        $op = $step->operation;
        $args = $step->values;
        $connections = array_fill_keys(array_keys($op->inputs), false);
        foreach ($step->sources as $key => $source) {
            $value = $this->evaluate($source->id, $steps, $cache, $remaining)->values()[$source->key];
            $args[$key] = isset($op->controls[$key]) ? $op->controls[$key]->read($value) : $value;
            $connections[$key] = true;
        }
        $result = $op->invoke(($this->resolve)($op->class), $args, new ExecutionContext($id, $connections));
        $values = $result->values();
        $previews = $result->previews();
        if (array_diff_key($values, $op->outputs) || array_diff_key($previews, $op->outputs)) {
            throw new InvalidGraph("Undeclared output or preview from $id");
        }
        foreach ($op->outputs as $key => $port) {
            if (! Signal::accepts($port->type, $values[$key] ?? null)) {
                throw new InvalidGraph("Expected $port->type from $id / $key");
            }
        }
        foreach ($previews as $preview) {
            if (! Signal::accepts('string', $preview)) {
                throw new InvalidGraph("Invalid preview from $id");
            }
        }
        foreach ([$values, $previews] as $items) {
            foreach ($items as $value) {
                if (is_string($value) && ($remaining -= strlen($value)) < 0) {
                    throw new InvalidGraph("Output from $id is too large");
                }
            }
        }

        return $cache[$id] = NodeResult::create($values,$previews);
    }
}
