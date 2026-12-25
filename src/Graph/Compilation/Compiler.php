<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Compilation;

use Maduser\Aldente\Graph\Catalog\Operation;
use Maduser\Aldente\Graph\Catalog\Registry;
use Maduser\Aldente\Graph\Exceptions\InvalidControl;
use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Graph\NodeError;
use Maduser\Aldente\Graph\Validation\DocumentSchema;
use Maduser\Aldente\Graph\Validation\TextLength;
use stdClass;

/**
 * Shapes guaranteed by workflow.schema.json. Only fields read by the compiler or workspace are listed.
 *
 * @phpstan-type Endpoint object{node:string,port:string}
 * @phpstan-type Binding object{id:string,target:Endpoint}
 * @phpstan-type Block object{id:string,type:string,values:stdClass,onError?:bool,asType?:string,routes?:list<object{id:string,label:string,value:string}>}&stdClass
 * @phpstan-type Scene object{annotations?:list<object{id:string,kind:string,text:string,members?:list<string>}>,nodes:list<Block>,cables:list<object{from:Endpoint,to:Endpoint}>}&stdClass
 * @phpstan-type Definition object{id:string,name:string,graph:Scene,inputs:list<Binding>,outputs:list<Binding>,parameters:list<Binding>,publication?:object{family:string,version:int}}&stdClass
 * @phpstan-type Contract object{inputs:list<Binding>,outputs:list<Binding>,parameters:list<Binding>}&stdClass
 * @phpstan-type Workflow object{root:Scene,definitions:list<Definition>,interface?:Contract}&stdClass
 * @phpstan-type Ports array<string,array<string,Slot>>
 */
final class Compiler
{
    private readonly DocumentSchema $schema;

    /** @var array<string,Definition> */
    private array $definitions = [];

    /** @var array<string,Step> */
    private array $steps = [];

    /** @var array<string,true> */
    private array $reached = [];

    /** @var array<string,array<string,true>> Includes wires with an unavailable endpoint. */
    private array $connected = [];

    private int $count = 0;

    public function __construct(private readonly Registry $registry)
    {
        $this->schema = new DocumentSchema(__DIR__.'/../../../workflow.schema.json');
    }

    /** @phpstan-assert Workflow $doc */
    public function validate(mixed $doc): void
    {
        try {
            $json = json_encode($doc, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (\JsonException $e) {
            throw new InvalidGraph('Invalid workflow JSON', previous: $e);
        }
        if (strlen($json) > 262144) {
            throw new InvalidGraph('Workflow exceeds 256 KiB');
        }
        $error = $this->schema->error($doc);
        if ($error !== null) {
            throw new InvalidGraph($error);
        }
    }

    /** Check even unplaced definitions. Drafts may have unplugged sockets.
     * @phpstan-assert Workflow $doc
     */
    public function compile(mixed $doc): Plan
    {
        return $this->build($doc, false);
    }

    /** Storage may preserve unresolved references. Never expose a partial plan to a caller.
     * @phpstan-assert Workflow $doc
     */
    public function validateForStorage(mixed $doc): void
    {
        $this->build($doc, true);
    }

    private function build(mixed $doc, bool $editing): Plan
    {
        $this->validate($doc);
        $this->validateAppearance($doc->root);
        foreach ($doc->definitions as $definition) {
            $this->validateAppearance($definition->graph);
        }
        $this->definitions = $this->reached = [];
        foreach ($doc->definitions as $d) {
            if (isset($this->definitions[$d->id]) || $this->registry->get($d->id) || ! $d->graph->nodes || trim($d->name) === '' || TextLength::utf16($d->name) > 48) {
                throw new InvalidGraph('Invalid or duplicate composition');
            }
            $this->definitions[$d->id] = $d;
        }
        $ports = $this->start($doc->root, $doc->interface ?? null, $editing);
        $this->validateInterface($ports);
        $root = $this->steps;
        foreach ($this->definitions as $d) {
            if (! isset($this->reached[$d->id])) {
                $this->start($d->graph, $d, $editing);
                new Plan($this->steps, []);
            }
        }

        return new Plan($root, $editing ? [] : $ports);
    }

    /** @return array{string,Plan} */
    public function composition(string $reference): array
    {
        $matches = array_filter($this->definitions, static fn ($d): bool => $d->id === $reference || $d->name === $reference);
        if (count($matches) !== 1) {
            throw new InvalidGraph("Choose a unique local composition name or ID: $reference");
        }
        $definition = array_values($matches)[0];
        $compiler = clone $this;
        $ports = $compiler->start($definition->graph, $definition, false);
        $compiler->validateInterface($ports);

        return [$definition->id, new Plan($compiler->steps, $ports)];
    }

    /** @param Ports $ports */
    private function validateInterface(array $ports): void
    {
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
                if (isset($inputs[$name]) || isset($used[$slot->id][$slot->key]) || isset($this->connected[$slot->id][$slot->key])) {
                    throw new InvalidGraph("Duplicate or connected workflow input $name");
                }
                $used[$slot->id][$slot->key] = true;
                $inputs[$name] = $slot;
            }
        }
    }

    /** @param Scene $graph */
    private function validateAppearance(stdClass $graph): void
    {
        $nodes = array_fill_keys(array_column($graph->nodes, 'id'), true);
        $ids = $nodes;
        $assigned = [];
        foreach ($graph->annotations ?? [] as $item) {
            if (isset($ids[$item->id]) || TextLength::utf16($item->text) > ($item->kind === 'note' ? 4096 : 80)) {
                throw new InvalidGraph('Duplicate annotation ID or oversized text');
            }
            $ids[$item->id] = true;
            foreach ($item->members ?? [] as $id) {
                if (! isset($nodes[$id]) || isset($assigned[$id])) {
                    throw new InvalidGraph('Unknown or repeated frame member');
                }
                $assigned[$id] = true;
            }
        }
    }

    /** @param Scene $graph
     * @param Definition|Contract|null $owner
     * @return Ports */
    private function start(stdClass $graph, ?stdClass $owner, bool $editing): array
    {
        $this->steps = $this->connected = [];
        $this->count = 0;

        return $this->expand($graph, '', [], $owner, $editing);
    }

    /** @param Block $block
     * @return Ports */
    private function leaf(string $id, Operation $op, object $block): array
    {
        $step = $this->steps[$id] = new Step($op, $block->routes ?? null, $block->asType ?? null);
        $ports = [];
        foreach (['outputs' => $step->outputs, 'inputs' => $step->inputs, 'parameters' => $op->schema->controls] as $side => $fields) {
            foreach ($fields as $key => $field) {
                $ports[$side][$key] = new Slot($id, $key, $field->type);
            }
        }

        if ($block->onError ?? false) {
            $ports['outputs']['onError'] = new Slot($id, 'onError', NodeError::class);
        }

        return $ports;
    }

    /**
     * Only a missing leaf may accept opaque port names. Enforce the declared
     * boundaries of compositions and installed nodes even in incomplete files.
     *
     * @param  array<array-key,Ports|string>  $children
     * @param  object{node:string,port:string}  $endpoint
     */
    private function slot(array $children, string $side, object $endpoint): Slot
    {
        $child = $children[$endpoint->node] ?? null;
        if (is_string($child)) {
            return new Slot($child, $endpoint->port, '$T');
        }

        return $child[$side][$endpoint->port] ?? throw new InvalidGraph("Unknown $side port {$endpoint->node}.{$endpoint->port}");
    }

    /** @param Scene $graph
     * @param (Definition|Contract)|null $owner
     * @param array<string,true> $stack
     * @return Ports */
    private function expand(stdClass $graph, string $prefix, array $stack, ?stdClass $owner, bool $editing): array
    {
        $children = [];
        $edges = [];
        if ($owner && is_string($owner->id ?? null)) {
            if (isset($stack[$owner->id])) {
                throw new InvalidGraph('Recursive composition');
            }
            $stack[$owner->id] = $this->reached[$owner->id] = true;
        }
        foreach ($graph->nodes as $n) {
            if (++$this->count > 500 || isset($children[$n->id])) {
                throw new InvalidGraph('Duplicate node or more than 500 expanded nodes');
            }
            $id = $prefix.$n->id;
            $op = $this->registry->get($n->type);
            if ($op) {
                $ports = $this->leaf($id, $op, $n);
                if ($this->steps[$id]->isLoop()) {
                    $edges[$n->id][] = $n->id.'#done';
                }
            } elseif (! isset($this->definitions[$n->type])) {
                if (! $editing) {
                    throw new InvalidGraph("Missing node implementation: $n->type. Install the node before running this workflow.");
                }
                $children[$n->id] = $id;

                continue;
            } else {
                if (isset($n->onError) || isset($n->asType) || isset($n->routes)) {
                    throw new InvalidGraph('Unexpected composition settings');
                }
                $d = $this->definitions[$n->type];
                $ports = $this->expand($d->graph, $id.'/', $stack, $d, $editing);
            }
            foreach (get_object_vars($n->values) as $key => $value) {
                $slot = $ports['parameters'][$key] ?? throw new InvalidControl($id, (string) $key, 'Unknown');
                if (! isset($this->steps[$slot->id])) {
                    continue;
                }
                $step = $this->steps[$slot->id];
                $step->values[$slot->key] = $step->operation->schema->controls[$slot->key]->read($value, $slot->id);
            }
            $children[$n->id] = $ports;
        }
        foreach ($graph->cables as $c) {
            $a = $this->slot($children, 'outputs', $c->from);
            $b = $this->slot($children, 'inputs', $c->to);
            $source = $this->steps[$a->id] ?? null;
            $step = $this->steps[$b->id] ?? null;
            if (isset($this->connected[$b->id][$b->key])) {
                throw new InvalidGraph("Already connected input {$b->id}.{$b->key}");
            }
            $this->connected[$b->id][$b->key] = true;
            if (! $source) {
                $step?->unavailableInput($b->key);
            } elseif ($step) {
                $step->sources[$b->key] = $a;
                if ($a->key === 'onError') {
                    $source->errorConsumers++;
                }
            }
            $from = $c->from->node;
            $to = $c->to->node;
            if ($a->id === $prefix.$from && $source?->isCompletion($a->key)) {
                $from .= '#done';
            }
            if ($step?->isReturn($b->key)) {
                $to .= '#done';
            }
            $edges[$from][] = $to;
        }
        $seen = [];
        foreach ($graph->nodes as $node) {
            $this->visit($node->id, $edges, $seen);
        }

        $public = [];
        if ($owner) {
            foreach (['inputs' => $owner->inputs, 'outputs' => $owner->outputs, 'parameters' => $owner->parameters] as $side => $bindings) {
                $used = [];
                foreach ($bindings as $binding) {
                    $target = $binding->target;
                    $slot = $this->slot($children, $side, $target);
                    if ($side === 'inputs' && ($this->steps[$slot->id] ?? null)?->isReturn($slot->key)) {
                        throw new InvalidGraph('Return must be connected inside the loop');
                    }
                    if (isset($used[$slot->id][$slot->key]) || isset($public[$side][$binding->id]) || ($side === 'inputs' && isset($this->connected[$slot->id][$slot->key]))) {
                        throw new InvalidGraph('Duplicate or occupied binding');
                    }
                    $public[$side][$binding->id] = $slot;
                    $used[$slot->id][$slot->key] = true;
                }
            }
        }

        return $public;
    }

    /** @param array<string,list<string>> $edges
     * @param array<string,bool> $seen */
    private function visit(string $id, array $edges, array &$seen): void
    {
        if (isset($seen[$id])) {
            if (! $seen[$id]) {
                throw new InvalidGraph('Circular connection');
            }

            return;
        }
        $seen[$id] = false;
        foreach ($edges[$id] ?? [] as $child) {
            $this->visit($child, $edges, $seen);
        }
        $seen[$id] = true;
    }
}
