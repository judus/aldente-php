<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Workspace;

use Maduser\Aldente\Graph\Compilation\Compiler;
use Maduser\Aldente\Graph\Validation\DocumentSchema;
use Maduser\Aldente\Graph\Validation\TextLength;
use Maduser\Aldente\Laravel\Exceptions\InvalidWorkspace;
use Maduser\Aldente\Laravel\Exceptions\WorkspaceStorageException;
use stdClass;

/**
 * @phpstan-import-type Definition from Compiler
 *
 * @phpstan-type StoredFile object{id:string,name:string,saved:?stdClass,draft:?stdClass,modified:int,favorite:bool}&stdClass
 * @phpstan-type Release object{entry:string,category:string,description:string,bundle:stdClass}
 * @phpstan-type Workspace object{active:string,open:list<string>,files:list<StoredFile>,releases:list<Release>}&stdClass
 */
final readonly class WorkspaceValidator
{
    private DocumentSchema $schema;

    public function __construct(private Compiler $compiler)
    {
        $this->schema = new DocumentSchema(__DIR__.'/../../../workspace.schema.json');
    }

    /** @phpstan-assert Workspace $space */
    private function validate(mixed $space): void
    {
        $reason = $this->schema->error($space);
        if ($reason !== null) {
            throw new InvalidWorkspace('Invalid workspace record. '.$reason);
        }
    }

    /** @return Workspace */
    public function stored(mixed $payload): stdClass
    {
        if (! is_string($payload)) {
            throw new WorkspaceStorageException('Invalid stored workspace payload');
        }
        try {
            $space = json_decode($payload, false, 64, JSON_THROW_ON_ERROR);
            $this->validate($space);

            return $space;
        } catch (\JsonException|InvalidWorkspace $error) {
            throw new WorkspaceStorageException('Invalid stored workspace', previous: $error);
        }
    }

    /** @param Workspace|null $old */
    public function check(mixed $space, ?stdClass $old): void
    {
        $this->validate($space);
        $ids = $names = [];
        foreach ($space->files as $file) {
            $name = mb_strtolower($file->name);
            if (isset($ids[$file->id]) || isset($names[$name]) || trim($name) !== $name || TextLength::utf16($file->name) > 80 || preg_match('~[\\\\/\x00-\x1f]|^\.+$~', $name)) {
                throw new InvalidWorkspace('Duplicate or invalid workflow');
            }
            $ids[$file->id] = $names[$name] = true;
            if (! $file->saved && ! $file->draft) {
                throw new InvalidWorkspace('Missing workflow');
            }
            if ($file->draft && ! in_array($file->id, $space->open, true)) {
                throw new InvalidWorkspace('Closed draft');
            }
            if ($file->draft) {
                $this->compiler->validateForStorage($file->draft);
            }
            if ($file->saved) {
                $this->compiler->validateForStorage($file->saved);
            }
        }
        if (array_diff($space->open, array_keys($ids)) || ! in_array($space->active, $space->open, true)) {
            throw new InvalidWorkspace('Invalid workflow tabs');
        }
        $prior = $old->releases ?? [];
        if (count($prior) > count($space->releases)) {
            throw new InvalidWorkspace('Cannot remove publications');
        }
        $entries = $history = $titles = [];
        foreach ($space->releases as $i => $release) {
            if (isset($prior[$i]) && json_encode($prior[$i]) !== json_encode($release)) {
                throw new InvalidWorkspace('Cannot overwrite publications');
            }
            $bundle = $release->bundle;
            $this->compiler->validateForStorage($bundle);
            $definitions = array_column($bundle->definitions, null, 'id');
            $entry = $definitions[$release->entry] ?? null;
            $link = $entry->publication ?? null;
            if (! $entry || ! $link || isset($entries[$release->entry]) || $bundle->root->nodes || trim($release->category) === '' || TextLength::utf16($release->description) > 500 || TextLength::utf16($release->category) > 48) {
                throw new InvalidWorkspace('Invalid release');
            }
            $this->consume($definitions, $entry);
            if ($definitions) {
                throw new InvalidWorkspace('Unreachable release definition');
            }
            $entries[$release->entry] = true;
            $name = mb_strtolower($entry->name);
            $last = $history[$link->family] ?? null;
            if (($titles[$name] ?? $link->family) !== $link->family || ($last['name'] ?? $entry->name) !== $entry->name || ($last['version'] ?? 0) + 1 !== $link->version) {
                throw new InvalidWorkspace('Invalid version history');
            }
            $history[$link->family] = ['name' => $entry->name, 'version' => $link->version];
            $titles[$name] = $link->family;
        }
    }

    /** @param array<array-key,Definition> $definitions
     * @param Definition $entry */
    private function consume(array &$definitions, stdClass $entry): void
    {
        unset($definitions[$entry->id]);
        foreach ($entry->graph->nodes as $node) {
            if (isset($definitions[$node->type])) {
                $this->consume($definitions, $definitions[$node->type]);
            }
        }
    }
}
