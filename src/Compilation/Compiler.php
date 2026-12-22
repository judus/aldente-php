<?php

declare(strict_types=1);

namespace Werft\Graph\Compilation;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use stdClass;
use Werft\Graph\Catalog\Operation;
use Werft\Graph\Catalog\Registry;
use Werft\Graph\Validation\InvalidGraph;
use Werft\Graph\Validation\Signal;
use Werft\Graph\Validation\TextLength;

/** @phpstan-type Ports array<string,array<string,Slot>> */
final class Compiler
{
    private readonly Validator $validator;

    private readonly stdClass $schema;

    /** @var array<string,stdClass> */
    private array $definitions = [];

    /** @var array<string,Step> */
    private array $steps = [];

    /** @var array<string,true> */
    private array $reached = [];

    private int $count = 0;

    public function __construct(private readonly Registry $registry)
    {
        $this->validator = new Validator;
        $this->schema = json_decode(file_get_contents(__DIR__.'/../../workflow.schema.json'), false, 64, JSON_THROW_ON_ERROR);
    }

    /** Check even unplaced definitions. Drafts may have unplugged sockets.
     * @return array<string,Step> */
    public function compile(mixed $doc): array
    {
        if (strlen(json_encode($doc, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) > 262144) {
            throw new InvalidGraph('Workflow exceeds 256 KiB');
        }
        $error = $this->validator->validate($doc, $this->schema)->error();
        if ($error) {
            throw new InvalidGraph((new ErrorFormatter)->formatFlat($error)[0] ?? 'Invalid workflow');
        }
        $this->definitions = $this->reached = [];
        foreach ($doc->definitions as $d) {
            if (isset($this->definitions[$d->id]) || $this->registry->get($d->id) || ! $d->graph->nodes || trim($d->name) === '' || TextLength::utf16($d->name) > 48) {
                throw new InvalidGraph('Invalid or duplicate composition');
            }
            $this->definitions[$d->id] = $d;
        }
        $this->start($doc->root);
        $root = $this->steps;
        foreach ($this->definitions as $d) {
            if (! isset($this->reached[$d->id])) {
                $this->start($d->graph, $d);
            }
        }

        return $root;
    }

    private function start(stdClass $graph, ?stdClass $owner = null): void
    {
        $this->steps = [];
        $this->count = 0;
        $this->expand($graph, '', [], $owner);
    }

    /** @return Ports */
    private function leaf(string $id, Operation $op): array
    {
        $this->steps[$id] = new Step($op);
        $ports = [];
        foreach (['outputs' => $op->schema->outputs, 'inputs' => $op->schema->inputs, 'parameters' => $op->schema->controls] as $side => $fields) {
            foreach ($fields as $key => $field) {
                $ports[$side][$key] = new Slot($id, $key, $field->type);
            }
        }

        return $ports;
    }

    /** @param array<string,true> $stack
     * @return Ports */
    private function expand(stdClass $graph, string $prefix, array $stack, ?stdClass $owner = null): array
    {
        $children = [];
        $edges = [];
        if ($owner) {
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
                $ports = $this->leaf($id, $op);
            } else {
                $d = $this->definitions[$n->type] ?? throw new InvalidGraph("Unknown node type $n->type");
                $ports = $this->expand($d->graph, $id.'/', $stack, $d);
            }
            foreach ($n->values as $key => $value) {
                $slot = $ports['parameters'][$key] ?? throw new InvalidGraph("Unknown control $key");
                $step = $this->steps[$slot->id];
                $step->values[$slot->key] = $step->operation->schema->controls[$slot->key]->read($value);
            }
            $children[$n->id] = $ports;
        }
        foreach ($graph->cables as $c) {
            $a = $children[$c->from->node]['outputs'][$c->from->port] ?? throw new InvalidGraph('Unknown output');
            $b = $children[$c->to->node]['inputs'][$c->to->port] ?? throw new InvalidGraph('Unknown input');
            $step = $this->steps[$b->id];
            if (! in_array($b->type, Signal::targets($a->type), true) || isset($step->sources[$b->key])) {
                throw new InvalidGraph('Incompatible or occupied input');
            }
            $step->sources[$b->key] = $a;
            $edges[$c->from->node][] = $c->to->node;
        }
        $seen = [];
        foreach ($graph->nodes as $node) {
            $this->visit($node->id, $edges, $seen);
        }

        $public = [];
        if ($owner) {
            foreach (['inputs', 'outputs', 'parameters'] as $side) {
                $used = [];
                foreach ($owner->$side as $binding) {
                    $target = $binding->target;
                    $slot = $children[$target->node][$side][$target->port] ?? throw new InvalidGraph('Unknown public binding');
                    if (isset($used[$slot->id][$slot->key]) || isset($public[$side][$binding->id]) || ($side === 'inputs' && isset($this->steps[$slot->id]->sources[$slot->key]))) {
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
