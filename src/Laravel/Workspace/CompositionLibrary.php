<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Workspace;

use Illuminate\Support\Str;
use Maduser\Aldente\Graph\Compilation\Compiler;
use Maduser\Aldente\Laravel\Exceptions\InvalidWorkspace;

/** @phpstan-import-type Release from WorkspaceValidator
 * @phpstan-import-type Definition from Compiler */
final readonly class CompositionLibrary
{
    public function __construct(private Compiler $compiler, private WorkflowLibrary $library) {}

    /** @param Release $release
     * @return array{entry:string,name:string,category:string,description:string,family:string,version:int} */
    public function describe(object $release): array
    {
        $doc = $release->bundle;
        $this->compiler->validate($doc);
        foreach ($doc->definitions as $d) {
            if ($d->id === $release->entry && isset($d->publication)) {
                return [
                    'entry' => $d->id,
                    'name' => $d->name,
                    'category' => $release->category,
                    'description' => $release->description,
                    'family' => $d->publication->family,
                    'version' => $d->publication->version,
                ];
            }
        }
        throw new InvalidWorkspace('Missing composition entry.');
    }

    /** @param array<string,Definition> $definitions
     * @param array<string,true> $seen */
    private function visit(array $definitions, string $type, array &$seen): void
    {
        if (! isset($definitions[$type]) || isset($seen[$type])) {
            return;
        }
        $seen[$type] = true;
        foreach ($definitions[$type]->graph->nodes as $node) {
            $this->visit($definitions, $node->type, $seen);
        }
    }

    /** @return array{entry:string,family:string,version:int,revision:string} */
    public function publish(string $owner, string $revision, string $file, string $type, ?string $family, string $category, string $description): array
    {
        $space = $this->library->snapshot($owner, $revision);
        $saved = $this->library->file($space, $file)->saved ?? throw new InvalidWorkspace('Save a workflow before publishing.');
        $doc = json_decode(json_encode($saved, JSON_THROW_ON_ERROR), false, 64, JSON_THROW_ON_ERROR);
        $this->compiler->compile($doc);
        $definitions = array_column($doc->definitions, null, 'id');
        $frozen = $tree = [];
        foreach ($definitions as $d) {
            if (isset($d->publication)) {
                $this->visit($definitions, $d->id, $frozen);
            }
        }
        if (! isset($definitions[$type]) || isset($frozen[$type])) {
            throw new InvalidWorkspace('Choose a local composition definition from the saved workflow.');
        }
        $this->visit($definitions, $type, $tree);
        $version = 1;
        $root = $definitions[$type];
        if ($family !== null) {
            foreach ($space->releases as $release) {
                $info = $this->describe($release);
                if ($info['family'] === $family) {
                    $version = $info['version'] + 1;
                    $root->name = $info['name'];
                }
            }
            if ($version === 1) {
                throw new InvalidWorkspace('Unknown composition family.');
            }
        }
        $family ??= (string) Str::uuid();
        $copies = array_intersect_key($definitions, $tree);
        foreach ($copies as $d) {
            if (! isset($frozen[$d->id])) {
                $d->id = (string) Str::uuid();
            }
        }
        foreach ($copies as $d) {
            foreach ($d->graph->nodes as $node) {
                $node->type = $copies[$node->type]->id ?? $node->type;
            }
        }
        $root->publication = (object) compact('family', 'version');
        $entry = $root->id;
        $bundle = (object) ['format' => 1, 'root' => ['nodes' => [], 'cables' => []], 'definitions' => array_values($copies)];
        $space->releases[] = (object) (compact('entry', 'category', 'description', 'bundle') + ['published' => now()->getTimestampMs(), 'source' => compact('file', 'type')]);
        $revision = $this->library->commit($owner, $revision, $space);

        return compact('entry', 'version', 'family', 'revision');
    }
}
