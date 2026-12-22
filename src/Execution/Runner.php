<?php

declare(strict_types=1);

namespace Werft\Graph\Execution;

use Closure;
use Werft\Graph\Compilation\Compiler;
use Werft\Graph\Compilation\Step;
use Werft\Graph\Exceptions\InvalidNodeOutput;
use Werft\Graph\Exceptions\InvalidRegistration;
use Werft\Graph\Exceptions\MissingInput;
use Werft\Graph\Exceptions\OutputLimitExceeded;
use Werft\Graph\NodeInterface;
use Werft\Graph\Validation\Signal;

final readonly class Runner
{
    /** @param Closure(class-string<NodeInterface>):NodeInterface $resolve */
    public function __construct(private Compiler $compiler, private Closure $resolve) {}

    /** @return list<array{id:string,title:string,value:string|int|bool|float}> */
    public function run(mixed $doc): array
    {
        $steps = $this->compiler->compile($doc);
        $used = [];
        foreach ($steps as $id => $step) {
            foreach ($step->operation->schema->inputs as $port => $_) {
                $source = $step->sources[$port] ?? null;
                if ($source) {
                    $used[$source->id][$source->key] = true;
                } elseif (! isset($step->values[$port])) {
                    throw new MissingInput((string) $id, $port);
                }
            }
        }

        $results = $cache = [];
        $remaining = 4194304;
        foreach ($steps as $id => $step) {
            $outputs = $this->evaluate((string) $id, $steps, $cache, $remaining);
            $schema = $step->operation->schema;
            foreach ($schema->outputs as $key => $port) {
                if (isset($used[$id][$key])) {
                    continue;
                }
                $value = $port->present($outputs[$key], (string) $id);
                if (is_string($value) && $value !== $outputs[$key] && ($remaining -= strlen($value)) < 0) {
                    throw new OutputLimitExceeded((string) $id, $key);
                }
                $results[] = ['id' => $id.'/'.$key, 'title' => $schema->name.' · '.$port->label, 'value' => $value];
            }
        }

        return $results;
    }

    /**
     * @param  array<string,Step>  $steps
     * @param  array<string,array<string,string|int|float|bool|object>>  $cache
     * @return array<string,string|int|float|bool|object>
     */
    private function evaluate(string $id, array $steps, array &$cache, int &$remaining): array
    {
        if (isset($cache[$id])) {
            return $cache[$id];
        }
        $step = $steps[$id];
        $schema = $step->operation->schema;
        $values = $step->values;
        foreach ($step->sources as $key => $source) {
            $value = $this->evaluate($source->id, $steps, $cache, $remaining)[$source->key];
            $values[$key] = isset($schema->controls[$key]) ? $schema->controls[$key]->read($value, $id) : $value;
        }

        $class = $step->operation->class;
        $node = ($this->resolve)($class);
        if (! $node instanceof $class) {
            throw new InvalidRegistration("Resolver must provide $class");
        }
        $outputs = $node->execute(new ExecutionContext($id, $values, array_keys($step->sources)));
        foreach (array_diff_key($outputs, $schema->outputs) as $name => $_) {
            throw new InvalidNodeOutput($id, $name, 'Undeclared output');
        }
        foreach ($schema->outputs as $key => $port) {
            if (! Signal::accepts($port->type, $outputs[$key] ?? null)) {
                throw new InvalidNodeOutput($id, $key, "Expected $port->type");
            }
            $value = $outputs[$key];
            if (is_string($value) && ($remaining -= strlen($value)) < 0) {
                throw new OutputLimitExceeded($id, $key);
            }
        }

        return $cache[$id] = $outputs;
    }
}
