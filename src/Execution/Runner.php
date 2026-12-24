<?php

declare(strict_types=1);

namespace Werft\Graph\Execution;

use Closure;
use Werft\Graph\Compilation\Compiler;
use Werft\Graph\ConditionalOutput;
use Werft\Graph\Exceptions\GraphException;
use Werft\Graph\Exceptions\InvalidGraph;
use Werft\Graph\Exceptions\InvalidNodeOutput;
use Werft\Graph\Exceptions\InvalidRegistration;
use Werft\Graph\Exceptions\OutputLimitExceeded;
use Werft\Graph\InputPolicy;
use Werft\Graph\JsonDocument;
use Werft\Graph\NodeError;
use Werft\Graph\NodeInterface;
use Werft\Graph\Nodes\LoopBreak;
use Werft\Graph\Nodes\LoopContinue;
use Werft\Graph\Validation\Signal;
use Werft\Graph\ValueList;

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
        $state = new RunState($plan->bind($inputs), $observe);
        $this->scope($state, null);
        $cache = $state->cache;
        $remaining = $state->remaining;
        $results = [];
        foreach ($plan->outputs as $name => $slot) {
            if (! isset($cache[$slot->id][$slot->key])) {
                continue;
            }
            $port = $plan->steps[$slot->id]->outputs[$slot->key];
            $value = $port->present($cache[$slot->id][$slot->key], $slot->id);
            if (is_string($value) && $value !== $cache[$slot->id][$slot->key] && ($remaining -= strlen($value)) < 0) {
                throw new OutputLimitExceeded($slot->id, $slot->key);
            }
            $results[] = ['id' => $name, 'title' => $name, 'value' => $value];
        }

        return $results;
    }

    /** A jump ends only the innermost iteration. No subsequent sibling side effects are scheduled. */
    private function scope(RunState $state, ?Iteration $iteration): ?string
    {
        $program = $state->program;
        foreach ($program->scopes[$iteration->send ?? ''] as $id) {
            $send = $program->loops[$id] ?? null;
            $batch = $send === null ? null : $this->loop($state, $send, $id, $iteration);
            $state->cache[$id] = $this->evaluate($id, $state, $iteration, $batch);
            $step = $program->plan->steps[$id];
            $class = $step->operation->class;
            if ($class === LoopBreak::class || $class === LoopContinue::class) {
                $trigger = $step->sources['trigger'];
                if (isset($state->cache[$trigger->id][$trigger->key])) {
                    return $class;
                }
            }
        }

        return null;
    }

    private function loop(RunState $state, string $send, string $return, ?Iteration $parent): ?ValueList
    {
        $program = $state->program;
        $source = $program->plan->steps[$send]->sources['collection'] ?? null;
        $collection = $source ? ($state->cache[$source->id][$source->key] ?? null) : $program->values[$send]['collection'];
        if ($collection === null) {
            return null;
        }
        $items = $collection instanceof JsonDocument ? $collection->jsonSerialize() : ($collection instanceof ValueList ? $collection->items : null);
        if (! is_array($items) || ! array_is_list($items)) {
            throw new InvalidGraph("Send $send requires a JSON array or a typed collection");
        }
        $count = count($items);
        if ($count > $state->iterations) {
            throw new InvalidGraph("Send $send exceeds the remaining run budget of $state->iterations iterations");
        }
        $state->iterations -= $count;
        $target = $program->plan->steps[$return]->sources['batch'];
        $results = [];
        foreach ($items as $index => $value) {
            if ($collection instanceof JsonDocument) {
                $value = JsonDocument::fromValue($value);
            }
            $iteration = new Iteration($send, $index, $count, $value, $parent);
            $jump = $this->scope($state, $iteration);
            $batch = $state->cache[$target->id][$target->key] ?? null;
            foreach ($program->scopes[$send] as $member) {
                unset($state->cache[$member]);
                if (isset($state->unhandled[$member])) {
                    throw $state->unhandled[$member]['error']->exception;
                }
            }
            if ($jump === LoopBreak::class) {
                break;
            }
            if ($jump === LoopContinue::class) {
                continue;
            }
            if ($batch instanceof ValueList) {
                if (($state->entries -= count($batch->items)) < 0) {
                    throw new OutputLimitExceeded($return, 'results');
                }
                foreach ($batch->items as $item) {
                    $results[] = $item;
                }
            }
        }

        return new ValueList($results);
    }

    /** @return array<string,string|int|float|bool|object> */
    private function evaluate(string $id, RunState $state, ?Iteration $iteration, ?ValueList $batch): array
    {
        $plan = $state->program->plan;
        $bound = $state->program->values;
        $observe = $state->observe;
        $cache = $state->cache;
        $remaining = &$state->remaining;
        $unhandled = &$state->unhandled;
        $step = $plan->steps[$id];
        $schema = $step->operation->schema;
        $defaults = $bound[$id];
        $sources = $step->sources;
        if (isset($state->program->loops[$id])) {
            if (! $batch) {
                if ($observe) {
                    $observe(new Frame($id, $step, [], [], skipped: true, iteration: $iteration));
                }

                return [];
            }
            $defaults['batch'] = $batch;
            $sources = [];
        }
        $values = [];
        // In dependency order every source has finished. An omitted key is
        // inactive, even when the connected control has a default.
        $active = [];
        foreach ($step->inputs as $key => $_) {
            $source = $sources[$key] ?? null;
            if (! $source || isset($cache[$source->id][$source->key])) {
                $active[] = $key;
            } else {
                unset($defaults[$key]);
            }
        }
        if ($schema->inputPolicy === InputPolicy::Any ? ! $active : count($active) !== count($step->inputs)) {
            if ($observe) {
                $observe(new Frame($id, $step, [], [], skipped: true, iteration: $iteration));
            }

            // Fail as soon as the last possible handler is skipped.
            foreach ($step->sources as $source) {
                if ($source->key !== 'onError' || ! isset($unhandled[$source->id])) {
                    continue;
                }
                if (--$unhandled[$source->id]['remaining'] === 0) {
                    $failure = $unhandled[$source->id]['error'];
                    if ($observe) {
                        $observe(new Frame($source->id, $plan->steps[$source->id], $failure->context->values(), error: $failure, unconsumed: true, iteration: $iteration));
                    }
                    throw $failure->exception;
                }
            }

            return [];
        }
        foreach ($active as $key) {
            $source = $sources[$key] ?? null;
            if (! $source) {
                $values[$key] = $defaults[$key];

                continue;
            }
            if ($source->key === 'onError') {
                unset($unhandled[$source->id]);
            }
            $value = $cache[$source->id][$source->key];
            $values[$key] = isset($schema->controls[$key]) ? $schema->controls[$key]->read($value, $id) : $value;
        }
        $values += $defaults;
        if ($observe) {
            $observe(new Frame($id, $step, $values, iteration: $iteration));
        }
        $class = $step->operation->class;
        $node = ($this->resolve)($class);
        if (! $node instanceof $class) {
            throw new InvalidRegistration("Resolver must provide $class");
        }
        $context = new ExecutionContext($id, $values, array_keys($step->sources), $step->routes, $iteration);
        try {
            $outputs = $node->execute($context);
        } catch (GraphException $error) {
            throw $error;
        } catch (\Exception $error) {
            $failure = new NodeError($schema->type, $context, $error);
            if ($observe) {
                $observe(new Frame($id, $step, $values, [], error: $failure, iteration: $iteration));
            }
            if ($step->errorConsumers === 0) {
                throw $error;
            }
            // A connected handler may itself be skipped by an inactive input.
            $unhandled[$id] = ['remaining' => $step->errorConsumers, 'error' => $failure];

            return ['onError' => $failure];
        }
        foreach (array_diff_key($outputs, $step->outputs) as $name => $_) {
            throw new InvalidNodeOutput($id, $name, 'Undeclared output');
        }
        $groups = [];
        foreach ($step->outputs as $key => $port) {
            if ($port instanceof ConditionalOutput) {
                if ($port->group !== null) {
                    $groups[$port->group] = ($groups[$port->group] ?? 0) + (int) array_key_exists($key, $outputs);
                }
                if (! array_key_exists($key, $outputs)) {
                    continue;
                }
            }
            $type = $step->type($port->type);
            if (! Signal::accepts($type, $outputs[$key] ?? null)) {
                throw new InvalidNodeOutput($id, $key, "Expected $type");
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
            $observe(new Frame($id, $step, $values, $outputs, iteration: $iteration));
        }

        return $outputs;
    }
}
