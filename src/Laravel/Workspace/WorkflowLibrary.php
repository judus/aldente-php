<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Workspace;

use Illuminate\Support\Str;
use Maduser\Aldente\Laravel\Exceptions\InvalidWorkspace;
use Maduser\Aldente\Laravel\Exceptions\WorkspaceConflict;
use stdClass;

/** @phpstan-import-type Workspace from WorkspaceValidator
 * @phpstan-import-type StoredFile from WorkspaceValidator */
final readonly class WorkflowLibrary
{
    public function __construct(private WorkspaceStore $store) {}

    /** @return Workspace */
    public function snapshot(string $owner, string $revision): stdClass
    {
        $state = $this->store->read($owner);
        if ($state['revision'] !== $revision || ! $state['workspace']) {
            throw new WorkspaceConflict;
        }

        return $state['workspace'];
    }

    /** @param Workspace|null $space
     * @return StoredFile */
    public function file(?stdClass $space, string $id): object
    {
        foreach ($space->files ?? [] as $file) {
            if ($file->id === $id) {
                return $file;
            }
        }
        abort(404);
    }

    public function commit(string $owner, ?string $revision, stdClass $space): string
    {
        return $this->store->save($owner, $revision, json_encode($space, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /** @return array{id:string,revision:string} */
    public function create(string $owner, ?string $revision, string $name, stdClass $document): array
    {
        $id = (string) Str::uuid();
        $space = $revision === null ? (object) ['active' => $id, 'open' => [$id], 'files' => [], 'releases' => []] : $this->snapshot($owner, $revision);
        $space->files[] = (object) ['id' => $id, 'name' => $name, 'saved' => $document, 'draft' => null, 'modified' => now()->getTimestampMs(), 'favorite' => false];

        return ['id' => $id, 'revision' => $this->commit($owner, $revision, $space)];
    }

    /** @param Workspace $space
     * @return StoredFile */
    private function editable(stdClass $space, string $id): object
    {
        $file = $this->file($space, $id);
        if ($file->draft) {
            throw new InvalidWorkspace('This workflow has a Studio draft. Save or discard it in Studio first.');
        }

        return $file;
    }

    public function update(string $owner, string $revision, string $id, ?string $name, stdClass $document): string
    {
        $space = $this->snapshot($owner, $revision);
        $file = $this->editable($space, $id);
        $file->name = $name ?? $file->name;
        $file->modified = now()->getTimestampMs();
        $file->saved = $document;

        return $this->commit($owner, $revision, $space);
    }

    public function delete(string $owner, string $revision, string $id): string
    {
        $space = $this->snapshot($owner, $revision);
        $this->editable($space, $id);
        if (count($space->files) === 1) {
            throw new InvalidWorkspace('Studio needs an active tab. Create another workflow before deleting the last one.');
        }
        $space->files = array_values(array_filter($space->files, fn ($file) => $file->id !== $id));
        $space->open = array_values(array_diff($space->open, [$id])) ?: [$space->files[0]->id];
        if ($space->active === $id) {
            $space->active = $space->open[0];
        }

        return $this->commit($owner, $revision, $space);
    }
}
