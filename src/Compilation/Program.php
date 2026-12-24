<?php

declare(strict_types=1);

namespace Werft\Graph\Compilation;

use Werft\Graph\Exceptions\InvalidGraph;
use Werft\Graph\Nodes\LoopBreak;
use Werft\Graph\Nodes\LoopContinue;
use Werft\Graph\Nodes\LoopReturn;
use Werft\Graph\Nodes\LoopSend;
use Werft\Graph\Nodes\LoopYield;

/** Topological instructions per Send. A Return executes its whole child scope as one parent instruction. */
final readonly class Program
{
    /** @var array<string,list<string>> */
    public array $scopes;

    /** @var array<string,string> Return to Send */
    public array $loops;

    /** @param array<string,array<string,string|bool|float|int|object>> $values */
    public function __construct(public Plan $plan, public array $values)
    {
        /** @var array<string,list<string>> $paths */
        $paths = [];
        $ends = $loops = $members = $controls = $dependencies = [];
        foreach ($plan->steps as $key => $step) {
            $id = (string) $key;
            $path = [];
            foreach ($step->sources as $source) {
                $other = $paths[$source->id];
                if (array_slice($path, 0, count($other)) === $other) {
                    continue;
                }
                if (array_slice($other, 0, count($path)) !== $path) {
                    throw new InvalidGraph("Cannot join independent iterations at $id. Connect their Return outputs instead.");
                }
                $path = $other;
            }
            $node = $step->operation->class;
            if ($node === LoopSend::class) {
                $path[] = $id;
            } elseif ($node === LoopReturn::class) {
                $send = array_pop($path);
                if ($send === null || isset($ends[$send])) {
                    throw new InvalidGraph("Return $id needs a path from exactly one open Send. Use one Return per loop.");
                }
                $ends[$send] = $id;
                $loops[$id] = $send;
            } elseif (in_array($node, [LoopBreak::class, LoopContinue::class, LoopYield::class], true)) {
                if (! $path) {
                    throw new InvalidGraph("$id must be inside a For Each branch");
                }
                if ($node !== LoopYield::class) {
                    $controls[end($path)][] = $id;
                }
            }
            $paths[$id] = $path;
            $members[$path ? end($path) : ''][] = $id;
        }
        foreach ($plan->outputs as $slot) {
            if ($paths[$slot->id]) {
                throw new InvalidGraph("Publish results through Return instead of iteration output $slot->id");
            }
        }
        // Hoist dependencies entering a loop, including those feeding side-effect-only branches.
        foreach ($plan->steps as $key => $step) {
            $id = (string) $key;
            $path = $paths[$id];
            if ($step->operation->class === LoopSend::class && ! isset($ends[$id])) {
                throw new InvalidGraph("Send $id needs a Return. Connect Yield or No yield to Return.");
            }
            if (isset($loops[$id])) {
                continue;
            }
            foreach ($step->sources as $source) {
                $depth = count($paths[$source->id]);
                if ($depth < count($path) && $source->key === 'onError') {
                    throw new InvalidGraph("Handle errors in the scope that produced them before entering $id");
                }
                $target = isset($path[$depth]) ? ($ends[$path[$depth]] ?? throw new InvalidGraph("Missing Return for {$path[$depth]}")) : $id;
                $dependencies[$target][] = $source->id;
            }
        }
        $scopes = ['' => []];
        foreach ($members as $scope => $ids) {
            $visited = [];
            $ordered = [];
            foreach ([...($controls[$scope] ?? []), ...$ids] as $id) {
                self::visit($id, $dependencies, $visited, $ordered);
            }
            $scopes[(string) $scope] = $ordered;
        }
        $this->scopes = $scopes;
        $this->loops = $loops;
    }

    /** @param array<string,list<string>> $dependencies
     * @param array<string,bool> $visited
     * @param list<string> $ordered */
    private static function visit(string $id, array $dependencies, array &$visited, array &$ordered): void
    {
        if (isset($visited[$id])) {
            if (! $visited[$id]) {
                throw new InvalidGraph("Loop depends on its own Return at $id");
            }

            return;
        }
        $visited[$id] = false;
        foreach ($dependencies[$id] ?? [] as $source) {
            self::visit($source, $dependencies, $visited, $ordered);
        }
        $visited[$id] = true;
        $ordered[] = $id;
    }
}
