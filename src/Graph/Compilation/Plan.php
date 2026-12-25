<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Compilation;

use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Graph\Exceptions\MissingInput;
use Maduser\Aldente\Graph\Validation\Signal;

/** @phpstan-import-type Ports from Compiler */
final readonly class Plan
{
    /** @var array<string,Slot> */
    public array $inputs;

    /** @var array<string,Slot> */
    public array $outputs;

    /** @var array<string,Step> Dependency order, shared by execution and breakpoints. */
    public array $steps;

    /** @var array<string,array{before:string,after:string}> */
    public array $boundaries;

    /**
     * @param  array<string,Step>  $steps
     * @param  Ports  $ports
     */
    public function __construct(array $steps, array $ports)
    {
        $ordered = $completed = [];
        // The scene is acyclic once each loop's start and completion are separated.
        // Resolve Send before its body, and Results only after the return source.
        $visit = static function (string $id, bool $finish) use (&$visit, &$ordered, &$completed, $steps): void {
            $step = $steps[$id];
            if (! isset($ordered[$id])) {
                foreach ($step->sources as $key => $source) {
                    if ($step->isReturn($key)) {
                        continue;
                    }
                    $visit($source->id, $steps[$source->id]->isCompletion($source->key));
                }
                $step->resolve($id, $ordered);
                $ordered[$id] = $step;
            }
            if ($finish && ! isset($completed[$id])) {
                $source = $step->sources['return'] ?? null;
                if ($source) {
                    $visit($source->id, $steps[$source->id]->isCompletion($source->key));
                }
                $step->resolveReturn($ordered);
                $completed[$id] = true;
            }
        };
        foreach ($steps as $id => $step) {
            $visit((string) $id, $step->isLoop());
        }
        foreach ($ports as $side => $bindings) {
            foreach ($bindings as $name => $slot) {
                $ports[$side][$name] = new Slot($slot->id, $slot->key, $ordered[$slot->id]->type($slot->type));
            }
        }
        $this->steps = $ordered;
        $boundaries = [];
        foreach ($ordered as $id => $_) {
            $path = '';
            foreach (explode('/', (string) $id) as $part) {
                $path = $path === '' ? $part : $path.'/'.$part;
                $boundaries[$path] = ['before' => $boundaries[$path]['before'] ?? (string) $id, 'after' => (string) $id];
            }
        }
        $this->boundaries = $boundaries;
        $this->inputs = ($ports['inputs'] ?? []) + ($ports['parameters'] ?? []);
        $this->outputs = $ports['outputs'] ?? [];
    }

    /** @return array{inputs:list<array<string,mixed>>,outputs:list<array{name:string,type:string}>} */
    public function schema(): array
    {
        $inputs = $outputs = [];
        foreach ($this->inputs as $name => $slot) {
            $step = $this->steps[$slot->id];
            $control = $step->operation->schema->controls[$slot->key] ?? null;
            $field = ['name' => $name, 'type' => $slot->type, 'required' => $control === null];
            if ($control) {
                $field['default'] = $step->values[$slot->key];
                $field['control'] = array_diff_key($control->spec(), array_flip(['key', 'initial', 'connectable']));
            }
            $inputs[] = $field;
        }
        foreach ($this->outputs as $name => $slot) {
            $outputs[] = ['name' => $name, 'type' => $slot->type];
        }

        return compact('inputs', 'outputs');
    }

    /**
     * @param  array<array-key,mixed>  $inputs
     */
    public function bind(array $inputs): Program
    {
        $values = [];
        foreach ($this->steps as $id => $step) {
            $values[$id] = $step->values;
        }
        foreach ($inputs as $name => $value) {
            $slot = $this->inputs[$name] ?? throw new InvalidGraph("Unknown workflow input $name");
            $control = $this->steps[$slot->id]->operation->schema->controls[$slot->key] ?? null;
            if ($control) {
                $value = $control->read($value, $slot->id);
            } elseif ($slot->type === 'float' && is_int($value)) {
                $value = (float) $value;
            }
            if ((! is_scalar($value) && ! is_object($value)) || ! Signal::accepts($slot->type, $value)) {
                throw new InvalidGraph("Expected $slot->type for workflow input $name");
            }
            $values[$slot->id][$slot->key] = $value;
        }
        foreach ($this->steps as $id => $step) {
            foreach ($step->inputs as $key => $input) {
                if ($step->isReturn($key)) {
                    continue;
                }
                if (str_contains($step->type($input->type), '$')) {
                    throw new InvalidGraph("Connect a typed source or choose the input type for $id");
                }
                if (! isset($step->sources[$key]) && ! isset($values[$id][$key])) {
                    throw new MissingInput((string) $id, $key);
                }
            }
        }

        return new Program($this, $values);
    }
}
