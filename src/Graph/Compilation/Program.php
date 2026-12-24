<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Compilation;

use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Graph\Nodes\Collections\LoopBreak;
use Maduser\Aldente\Graph\Nodes\Collections\LoopContinue;

/** Topological instructions for the root and each For Each body. */
final readonly class Program
{
    /** @var array<string,list<string>> */
    public array $scopes;

    /** @param array<string,array<string,string|bool|float|int|object>> $values */
    public function __construct(public Plan $plan, public array $values)
    {
        /** @var array<string,list<string>> $paths */
        $paths = [];
        $members = ['' => []];
        $controls = $dependencies = [];
        foreach ($plan->steps as $key => $step) {
            $id = (string) $key;
            $path = [];
            foreach ($step->sources as $input => $source) {
                if ($step->isReturn($input)) {
                    continue;
                }
                $other = self::path($source, $paths, $plan);
                if (array_slice($path, 0, count($other)) === $other) {
                    continue;
                }
                if (array_slice($other, 0, count($path)) !== $path) {
                    throw new InvalidGraph("Cannot join independent iterations at $id. Connect their Results outputs instead.");
                }
                $path = $other;
            }
            $node = $step->operation->class;
            if ($step->isLoop()) {
                $members[$id] = [];
            } elseif (in_array($node, [LoopBreak::class, LoopContinue::class], true)) {
                if (! $path) {
                    throw new InvalidGraph("$id must be inside a For Each branch");
                }
                $controls[end($path)][] = $id;
            }
            $paths[$id] = $path;
            $members[$path ? end($path) : ''][] = $id;
        }
        foreach ($plan->outputs as $slot) {
            if (self::path($slot, $paths, $plan)) {
                throw new InvalidGraph("Publish results through Results instead of iteration output $slot->id");
            }
        }
        // Hoist dependencies entering a loop, including those feeding side-effect-only branches.
        foreach ($plan->steps as $key => $step) {
            $id = (string) $key;
            $path = $paths[$id];
            foreach ($step->sources as $input => $source) {
                if ($step->isReturn($input)) {
                    if ($source->key === 'onError' || self::path($source, $paths, $plan) !== [...$path, $id]) {
                        throw new InvalidGraph("Return must come from the current iteration of $id");
                    }

                    continue;
                }
                $producer = $plan->steps[$source->id];
                if ($producer->isLoop() && ! $producer->isCompletion($source->key)) {
                    continue;
                }
                $depth = count($paths[$source->id]);
                if ($depth < count($path) && $source->key === 'onError') {
                    throw new InvalidGraph("Handle errors in the scope that produced them before entering $id");
                }
                $target = $path[$depth] ?? $id;
                $dependencies[$target][] = $source->id;
            }
        }
        $scopes = [];
        foreach ($members as $scope => $ids) {
            $visited = [];
            $ordered = [];
            foreach ([...($controls[$scope] ?? []), ...$ids] as $id) {
                self::visit($id, $dependencies, $visited, $ordered);
            }
            $scopes[(string) $scope] = $ordered;
        }
        $this->scopes = $scopes;
    }

    /** @param array<string,list<string>> $paths
     * @return list<string> */
    private static function path(Slot $source, array $paths, Plan $plan): array
    {
        $step = $plan->steps[$source->id];
        $path = $paths[$source->id];
        if ($step->isLoop() && ! $step->isCompletion($source->key)) {
            $path[] = $source->id;
        }

        return $path;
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
