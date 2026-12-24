<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Execution;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maduser\Aldente\Graph\Compilation\Compiler;
use Maduser\Aldente\Graph\Compilation\Plan;
use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Laravel\Nodes\SaveFile;
use Maduser\Aldente\Laravel\Source\SourceStore;
use stdClass;

final readonly class RunQueue
{
    public function __construct(private Compiler $compiler, private SourceStore $sources) {}

    public static function checkBreakpoint(string $node, string $phase): void
    {
        if (! preg_match('~^[a-zA-Z0-9_-]{1,64}(?:/[a-zA-Z0-9_-]{1,64})*$~D', $node) || ! in_array($phase, ['before', 'after'], true)) {
            throw new InvalidGraph('Invalid breakpoint');
        }
    }

    public function prepare(mixed $document, stdClass $inputs): Plan
    {
        $plan = $this->compiler->compile($document);
        if (! $plan->steps) {
            throw new InvalidGraph('Add a node before running.');
        }
        $values = get_object_vars($inputs);
        foreach ($values as $value) {
            if (! is_scalar($value)) {
                throw new InvalidGraph('Remote inputs must be scalar values');
            }
        }
        $bound = $plan->bind($values)->values;
        foreach ($plan->steps as $id => $step) {
            if (is_subclass_of($step->operation->class, SaveFile::class)) {
                $pattern = $bound[$id]['filename'];
                if (! is_string($pattern)) {
                    throw new InvalidGraph('Expected a filename');
                }
                $step->operation->class::target($pattern, now(), (string) Str::uuid());
            }
        }

        return $plan;
    }

    /** @return list<string> */
    public function submit(string $owner, string $actor, string $workflow, string $name, mixed $document, stdClass $inputs, stdClass $breakpoints, int $copies, bool $next, ?string $scope = null, string $exceptions = 'never', bool $capture = false): array
    {
        if (! Str::isUuid($workflow) || trim($name) === '' || mb_strlen($name) > 80 || $copies < 1 || $copies > 20) {
            throw new InvalidGraph('Invalid workflow or copy count');
        }
        if (! in_array($exceptions, ['never', 'unhandled', 'all'], true)) {
            throw new InvalidGraph('Invalid exception breakpoint');
        }
        $plan = $this->prepare($document, $inputs);
        $points = get_object_vars($breakpoints);
        foreach ($points as $node => $phase) {
            if (! is_string($phase)) {
                throw new InvalidGraph('Invalid pause phase');
            }
            self::checkBreakpoint((string) $node, $phase);
            if (! isset($plan->boundaries[$node])) {
                throw new InvalidGraph("Unknown breakpoint $node");
            }
        }
        $snapshot = json_encode(compact('document', 'inputs', 'capture'), JSON_THROW_ON_ERROR);

        $ids = [];
        $insert = function () use (&$ids, $exceptions, $scope, $owner, $actor, $workflow, $name, $snapshot, $points, $copies, $next, $plan): void {
            for ($i = 0; $i < $copies; $i++) {
                $ids[] = $uuid = (string) Str::uuid();
                Run::query()->create(compact('exceptions', 'scope', 'uuid', 'owner', 'actor', 'workflow', 'name', 'snapshot') + ['priority' => (int) $next, 'status' => 'queued', 'total' => count($plan->steps), 'breakpoints' => $points, 'boundaries' => $plan->boundaries]);
            }

        };
        $this->sources->withCatalog(fn () => DB::transaction($insert));

        return $ids;
    }
}
