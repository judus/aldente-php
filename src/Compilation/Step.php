<?php

declare(strict_types=1);

namespace Werft\Graph\Compilation;

use Werft\Graph as G;
use Werft\Graph\Catalog\Operation;
use Werft\Graph\Exceptions\InvalidGraph;
use Werft\Graph\UI;
use Werft\Graph\Validation\Signal;

final class Step
{
    /** @var array<string,Slot> */
    public array $sources = [];

    /** @var array<string,bool|int|float|string> */
    public array $values;

    public int $errorConsumers = 0;

    /** @var array<string,G\Input> */
    public readonly array $inputs;

    /** @var array<string,G\Output> */
    public readonly array $outputs;

    /** @var list<G\Route> */
    public readonly array $routes;

    private ?string $inferred = null;

    /** @param list<object{id:string,label:string,value:string}>|null $rows */
    public function __construct(public readonly Operation $operation, ?array $rows, private readonly ?string $asType)
    {
        $schema = $operation->schema;
        $this->values = array_map(fn (UI\Control $control) => $control->default, $schema->controls);
        $routing = $schema->routing;
        if ($rows !== null && ! $routing) {
            throw new InvalidGraph('Unexpected routes');
        }
        $this->routes = $routing ? ($rows === null ? $routing->defaults() : $routing->read($rows)) : [];
        $inputs = $schema->inputs;
        $outputs = $schema->outputs;
        foreach ($this->routes as $row) {
            if ($routing === G\Routing::Inputs) {
                if (isset($inputs[$row->id]) || isset($schema->controls[$row->id])) {
                    throw new InvalidGraph('Duplicate input');
                }
                $inputs[$row->id] = new G\Input($row->id, G\TypeVariable::T, $row->label);
            }
            if ($routing === G\Routing::Cases) {
                if (isset($outputs[$row->id]) || $row->id === 'onError') {
                    throw new InvalidGraph('Reserved case');
                }
                $outputs[$row->id] = new G\ConditionalOutput($row->id, G\TypeVariable::T, $row->label, 'case');
            }
        }
        $this->inputs = $inputs;
        $this->outputs = $outputs;
    }

    public function type(string $type): string
    {
        if ($this->inferred === null) {
            return $type;
        }

        return match ($type) {
            G\TypeVariable::T->value => $this->inferred,
            G\TypeVariable::Collection->value, G\TypeVariable::Sequence->value => "list<{$this->inferred}>",
            default => $type,
        };
    }

    /** Resolve in dependency order, after composition ports have been expanded.
     * @param  array<string,Step>  $steps
     */
    public function resolve(string $id, array $steps): void
    {
        $common = null;
        $generic = false;
        foreach ($this->inputs as $key => $input) {
            $variable = G\TypeVariable::tryFrom($input->type);
            $generic = $generic || $variable !== null;
            $source = $this->sources[$key] ?? null;
            if (! $source) {
                continue;
            }
            $signal = $steps[$source->id]->type($source->type);
            if (str_contains($signal, G\TypeVariable::T->value)) {
                continue;
            }
            if ($variable === G\TypeVariable::Collection || $variable === G\TypeVariable::Sequence) {
                if ($variable !== G\TypeVariable::Sequence || $signal !== G\JsonDocument::class) {
                    $signal = Signal::element($signal) ?? throw new G\Exceptions\IncompatibleSocket($source->id.'.'.$source->key, $id.'.'.$key, $signal, $input->type);
                }
            }
            $targets = Signal::targets($signal);
            if ($variable) {
                $common = $common === null ? $targets : array_values(array_intersect($common, $targets));
                if (! $common) {
                    throw new InvalidGraph('No common input type');
                }
            } elseif (! in_array($input->type, $targets, true)) {
                throw new G\Exceptions\IncompatibleSocket($source->id.'.'.$source->key, $id.'.'.$key, $signal, $input->type);
            }
        }
        if ($this->asType !== null) {
            if (! $generic || ! in_array($this->asType, $common ?? Signal::SCALARS, true)) {
                throw new InvalidGraph('Invalid explicit socket type');
            }
            $this->inferred = $this->asType;
        } elseif ($common) {
            foreach ($common as $candidate) {
                if (! array_diff($common, Signal::targets($candidate))) {
                    $this->inferred = $candidate;
                    break;
                }
            }
        }
    }
}
