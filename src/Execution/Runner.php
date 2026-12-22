<?php

declare(strict_types=1);

namespace Werft\Graph\Execution;

use Closure;
use Werft\Graph\Compilation\Compiler;
use Werft\Graph\Compilation\Plan;
use Werft\Graph\ConditionalOutput;
use Werft\Graph\Exceptions\GraphException;
use Werft\Graph\Exceptions\InvalidNodeOutput;
use Werft\Graph\Exceptions\InvalidRegistration;
use Werft\Graph\Exceptions\OutputLimitExceeded;
use Werft\Graph\InputPolicy;
use Werft\Graph\NodeError;
use Werft\Graph\NodeInterface;
use Werft\Graph\Validation\Signal;

final readonly class Runner
{
    /** @param Closure(class-string<NodeInterface>):NodeInterface $resolve */
    public function __construct(private Compiler $compiler, private Closure $resolve) {}

    /**
     * @param  array<array-key,mixed>  $inputs
     * @param  Closure(Frame):void|null  $observe
     * @return list<array{id:string,title:string,value:string|int|bool|float}>
     */
    public function run(mixed $doc, array $inputs = [], ?Closure $observe = null): array
    {
        $plan = $this->compiler->compile($doc);
        $values = $plan->bind($inputs);
        $cache = [];
        $remaining = 4194304;
        $unhandled = [];
        foreach ($plan->steps as $id => $_) {
            $cache[$id] = $this->evaluate((string) $id, $plan, $values, $cache, $remaining, $observe, $unhandled);
        }
        if ($unhandled) {
            throw reset($unhandled)->exception;
        }
        $results = [];
        foreach ($plan->outputs as $name => $slot) {
            if ($slot->key === 'onError' || ! isset($cache[$slot->id][$slot->key])) {
                continue;
            }
            $port = $plan->steps[$slot->id]->operation->schema->outputs[$slot->key];
            $value = $port->present($cache[$slot->id][$slot->key], $slot->id);
            if (is_string($value) && $value !== $cache[$slot->id][$slot->key] && ($remaining -= strlen($value)) < 0) {
                throw new OutputLimitExceeded($slot->id, $slot->key);
            }
            $results[] = ['id' => $name, 'title' => $name, 'value' => $value];
        }

        return $results;
    }

    /**
     * @param  array<string,NodeError>  $unhandled
     * @param  array<string,array<string,string|int|float|bool|object>>  $bound
     * @param  array<string,array<string,string|int|float|bool|object>>  $cache
     * @param  Closure(Frame):void|null  $observe
     * @return array<string,string|int|float|bool|object>
     */
    private function evaluate(string $id, Plan $plan, array $bound, array $cache, int &$remaining, ?Closure $observe, array &$unhandled): array
    {
        $step = $plan->steps[$id];
        $schema = $step->operation->schema;
        $values = $bound[$id];
        // In dependency order every source has finished. An omitted key is
        // inactive, even when the connected control has a default.
        $active = [];
        foreach ($schema->inputs as $key => $_) {
            $source = $step->sources[$key] ?? null;
            if (! $source || isset($cache[$source->id][$source->key])) {
                $active[] = $key;
            } else {
                unset($values[$key]);
            }
        }
        if ($schema->inputPolicy === InputPolicy::Any ? ! $active : count($active) !== count($schema->inputs)) {
            if ($observe) {
                $observe(new Frame($id, $step, [], [], skipped: true));
            }

            return [];
        }
        foreach ($active as $key) {
            $source = $step->sources[$key] ?? null;
            if (! $source) {
                continue;
            }
            if ($source->key === 'onError') {
                unset($unhandled[$source->id]);
            }
            $value = $cache[$source->id][$source->key];
            $values[$key] = isset($schema->controls[$key]) ? $schema->controls[$key]->read($value, $id) : $value;
        }
        if ($observe) {
            $observe(new Frame($id, $step, $values));
        }
        $class = $step->operation->class;
        $node = ($this->resolve)($class);
        if (! $node instanceof $class) {
            throw new InvalidRegistration("Resolver must provide $class");
        }
        $context = new ExecutionContext($id, $values, array_keys($step->sources));
        try {
            $outputs = $node->execute($context);
        } catch (GraphException $error) {
            throw $error;
        } catch (\Exception $error) {
            $failure = new NodeError($schema->type, $context, $error);
            if ($observe) {
                $observe(new Frame($id, $step, $values, [], error: $failure));
            }
            if (! $step->routesError) {
                throw $error;
            }
            // A connected handler may itself be skipped by an inactive input.
            $unhandled[$id] = $failure;

            return ['onError' => $failure];
        }
        foreach (array_diff_key($outputs, $schema->outputs) as $name => $_) {
            throw new InvalidNodeOutput($id, $name, 'Undeclared output');
        }
        $groups = [];
        foreach ($schema->outputs as $key => $port) {
            if ($port instanceof ConditionalOutput) {
                if ($port->group !== null) {
                    $groups[$port->group] = ($groups[$port->group] ?? 0) + (int) array_key_exists($key, $outputs);
                }
                if (! array_key_exists($key, $outputs)) {
                    continue;
                }
            }
            if (! Signal::accepts($port->type, $outputs[$key] ?? null)) {
                throw new InvalidNodeOutput($id, $key, "Expected $port->type");
            }
            $value = $outputs[$key];
            if (is_string($value) && ($remaining -= strlen($value)) < 0) {
                throw new OutputLimitExceeded($id, $key);
            }
        }

        foreach ($groups as $group => $count) {
            if ($count !== 1) {
                throw new InvalidNodeOutput($id, $group, 'Expected exactly one active output');
            }
        }
        if ($observe) {
            $observe(new Frame($id, $step, $values, $outputs));
        }

        return $outputs;
    }
}
