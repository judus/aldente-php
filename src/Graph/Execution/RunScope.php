<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Execution;

use Closure;
use Maduser\Aldente\Graph\Compilation\Compiler;
use Maduser\Aldente\Graph\Exceptions\InvalidGraph;

/** All calls in one invocation share resource limits, never intermediate values. */
final class RunScope
{
    public int $remaining = 4194304;

    public int $iterations = 10000;

    public int $entries = 100000;

    private int $calls = 256;

    /** @var array<string,true> */
    private array $active = [];

    /** @param Closure():void|null $checkpoint */
    public function __construct(private readonly Compiler $compiler, private readonly Runner $runner, private readonly ?Closure $checkpoint) {}

    public function check(): void
    {
        if ($this->checkpoint) {
            ($this->checkpoint)();
        }
    }

    public function composition(string $reference): Composition
    {
        [$id,$plan] = $this->compiler->composition($reference);

        return new Composition($plan, function (array $inputs) use ($plan, $id): array {
            if (isset($this->active[$id]) || count($this->active) >= 8 || --$this->calls < 0) {
                throw new InvalidGraph('Recursive composition or exceeded the nested call budget.');
            }
            $this->active[$id] = true;
            try {
                $this->check();
                $state = new RunState($plan->bind($inputs), null, $this);
                $this->runner->evaluatePlan($state);
                $result = [];
                foreach ($plan->outputs as $name => $out) {
                    $result[$name] = $state->cache[$out->id][$out->key] ?? throw new InvalidGraph("Inactive composition output $name");
                }

                return $result;
            } finally {
                unset($this->active[$id]);
            }
        });
    }
}
