<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Source;

use Illuminate\Support\Facades\DB;
use Maduser\Aldente\Graph\Compilation\Compiler;
use Maduser\Aldente\Laravel\Execution\Run;
use Maduser\Aldente\Laravel\Workspace\WorkspaceValidator;
use stdClass;

/** @phpstan-import-type Workspace from WorkspaceValidator */
final readonly class NodeUsage
{
    public function __construct(private WorkspaceValidator $validator, private Compiler $compiler) {}

    /** @param Workspace $space
     * @return \Generator<int,array{kind:string,id:string}> */
    public function references(stdClass $space, string $type): \Generator
    {
        foreach ($space->files as $file) {
            foreach (['saved', 'draft'] as $kind) {
                if ($file->$kind && $this->uses($file->$kind, $type)) {
                    yield ['kind' => $kind, 'id' => $file->id];
                }
            }
        }
        foreach ($space->releases as $release) {
            if ($this->uses($release->bundle, $type)) {
                yield ['kind' => 'release', 'id' => $release->entry];
            }
        }
    }

    public function inUse(string $type): bool
    {
        foreach (DB::table('aldente_workspaces')->select('payload')->cursor() as $row) {
            if ($this->references($this->validator->stored($row->payload), $type)->valid()) {
                return true;
            }
        }
        foreach (Run::query()->whereIn('status', Run::ACTIVE)->select('snapshot')->cursor() as $run) {
            if (! is_string($run->snapshot)) {
                return true;
            }
            $job = json_decode($run->snapshot, false, 64, JSON_THROW_ON_ERROR);
            if (! $job instanceof stdClass || ! ($job->document ?? null) instanceof stdClass || $this->uses($job->document, $type)) {
                return true;
            }
        }

        return false;
    }

    private function uses(stdClass $doc, string $type): bool
    {
        $this->compiler->validate($doc);
        foreach ([$doc->root, ...array_column($doc->definitions, 'graph')] as $graph) {
            foreach ($graph->nodes as $node) {
                if ($node->type === $type) {
                    return true;
                }
            }
        }

        return false;
    }
}
