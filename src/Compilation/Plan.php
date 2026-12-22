<?php

declare(strict_types=1);

namespace Werft\Graph\Compilation;

use Werft\Graph\Exceptions\InvalidGraph;
use Werft\Graph\Exceptions\MissingInput;
use Werft\Graph\TypeVariable;
use Werft\Graph\Validation\Signal;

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
        $ordered = [];
        foreach ($steps as $id => $_) {
            self::schedule((string) $id, $steps, $ordered);
        }
        foreach ($ordered as $id => $step) {
            $step->resolve((string) $id, $ordered);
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
        $inputs = [];
        $used = [];
        foreach (['inputs', 'parameters', 'outputs'] as $side) {
            foreach ($ports[$side] ?? [] as $name => $slot) {
                if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,63}$/D', (string) $name)) {
                    throw new InvalidGraph('Use a public name beginning with a letter, followed by letters, digits or underscores');
                }
                if ($side === 'outputs') {
                    if ($slot->key === 'onError') {
                        throw new InvalidGraph('Route onError through a handler before publishing a result');
                    }

                    continue;
                }
                if (isset($inputs[$name]) || isset($used[$slot->id][$slot->key]) || isset($steps[$slot->id]->sources[$slot->key])) {
                    throw new InvalidGraph("Duplicate or connected workflow input $name");
                }
                $used[$slot->id][$slot->key] = true;
                $inputs[$name] = $slot;
            }
        }
        $this->inputs = $inputs;
        $this->outputs = $ports['outputs'] ?? [];
    }

    /**
     * @param  array<string,Step>  $steps
     * @param  array<string,Step>  $ordered
     */
    private static function schedule(string $id, array $steps, array &$ordered): void
    {
        if (isset($ordered[$id])) {
            return;
        }
        foreach ($steps[$id]->sources as $source) {
            self::schedule($source->id, $steps, $ordered);
        }
        $ordered[$id] = $steps[$id];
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
     * @return array<string,array<string,string|bool|float|int|object>>
     */
    public function bind(array $inputs): array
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
                if ($step->type($input->type) === TypeVariable::T->value) {
                    throw new InvalidGraph("Connect a typed source or choose the input type for $id");
                }
                if (! isset($step->sources[$key]) && ! isset($values[$id][$key])) {
                    throw new MissingInput((string) $id, $key);
                }
            }
        }

        return $values;
    }
}
