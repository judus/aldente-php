<?php

declare(strict_types=1);

namespace Werft\Graph;

use Closure;

final readonly class Runner
{
    /** @param Closure(class-string):callable $resolve */
    public function __construct(private Compiler $compiler, private Closure $resolve) {}

    /** @return list<array{id:string,title:string,value:string|int|bool}> */
    public function run(mixed $doc): array
    {
        $steps = $this->compiler->compile($doc);
        $sinks = $steps;
        foreach ($steps as $id => $step) {
            foreach ($step->operation->inputs as $port => $_) {
                $source = $step->sources[$port] ?? throw new InvalidGraph("Connect $id / $port before running.");
                unset($sinks[$source]);
            }
        }
        $results = $values = [];
        $remaining = 4194304;
        foreach ($sinks as $id => $step) {
            $value = $this->evaluate((string) $id, $steps, $values, $remaining);
            $results[] = ['id' => (string) $id, 'title' => $step->operation->node->title, 'value' => $value];
        }

        return $results;
    }

    /** @param array<string,Step> $steps
     * @param array<string,string|bool|int> $values */
    private function evaluate(string $id, array $steps, array &$values, int &$remaining): string|bool|int
    {
        if (isset($values[$id])) {
            return $values[$id];
        }
        $step = $steps[$id];
        $args = $step->values;
        foreach ($step->sources as $key => $source) {
            $args[$key] = $this->evaluate($source, $steps, $values, $remaining);
        }
        $op = $step->operation;
        $value = ($this->resolve)($op->class)(...$args);
        if (! Operation::accepts($op->output, $value)) {
            throw new \UnexpectedValueException("Invalid result from $id");
        }
        if (is_string($value) && (($remaining -= strlen($value)) < 0 || ! mb_check_encoding($value, 'UTF-8'))) {
            throw new InvalidGraph("Output from $id is invalid or too large");
        }

        return $values[$id] = $value;
    }
}
