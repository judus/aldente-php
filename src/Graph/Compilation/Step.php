<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Compilation;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Graph\Catalog\Operation;
use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Graph\Validation\Signal;
use Maduser\Aldente\UI;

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

    /** @var array<string,true> Inputs supplied by missing nodes during storage validation. */
    private array $unavailable = [];

    private bool $unresolvedType = false;

    private ?string $inferred = null;

    private ?string $returned = null;

    public function unavailableInput(string $key): void
    {
        $this->unavailable[$key] = true;
    }

    public function isLoop(): bool
    {
        return $this->operation->class === G\Nodes\Collections\ForEachNode::class;
    }

    public function isReturn(string $key): bool
    {
        return $this->isLoop() && $key === 'return';
    }

    public function isCompletion(string $key): bool
    {
        return $this->isLoop() && in_array($key, ['results', 'resultCount'], true);
    }

    /** @param array<string,Step> $steps */
    public function resolveReturn(array $steps): void
    {
        if (isset($this->unavailable['return'])) {
            $this->unresolvedType = true;

            return;
        }
        $source = $this->sources['return'] ?? null;
        if ($source && $steps[$source->id]->unresolvedType) {
            $this->unresolvedType = true;
        }
        $this->returned = $source ? $steps[$source->id]->type($source->type) : $this->type(G\TypeVariable::T->value);
    }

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
        $item = $this->inferred;
        $returned = $this->returned;

        return match (G\TypeVariable::tryFrom($type)) {
            G\TypeVariable::T => $item ?? $type,
            G\TypeVariable::Collection, G\TypeVariable::Sequence => $item === null ? $type : "list<$item>",
            G\TypeVariable::Nested => $item === null ? $type : "list<list<$item>>",
            G\TypeVariable::ReturnValue => $returned ?? $type,
            G\TypeVariable::Results => $returned === null ? $type : "list<$returned>",
            null => $type,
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
            if ($variable === G\TypeVariable::ReturnValue) {
                continue;
            }
            $generic = $generic || $variable !== null;
            $source = $this->sources[$key] ?? null;
            if (! $source) {
                if ($variable && isset($this->unavailable[$key])) {
                    $this->unresolvedType = true;
                }

                continue;
            }
            $signal = $steps[$source->id]->type($source->type);
            if (str_contains($signal, '$')) {
                if ($variable && $steps[$source->id]->unresolvedType) {
                    $this->unresolvedType = true;
                }

                continue;
            }
            if ($variable === G\TypeVariable::Nested) {
                $signal = Signal::element(Signal::element($signal) ?? '') ?? throw new G\Exceptions\IncompatibleSocket($source->id.'.'.$source->key, $id.'.'.$key, $signal, $input->type);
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
        // An explicit object/interface choice may depend entirely on a missing
        // producer. Keep the saved choice opaque until its catalog is available.
        if ($common === null && $this->unresolvedType) {
            return;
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
