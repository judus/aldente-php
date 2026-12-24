<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Workspace;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maduser\Aldente\Laravel\Exceptions\InvalidWorkspace;
use Maduser\Aldente\Laravel\Exceptions\WorkspaceConflict;
use Maduser\Aldente\Laravel\Exceptions\WorkspaceStorageException;
use Maduser\Aldente\Laravel\Source\SourceStore;

/** @phpstan-import-type Workspace from WorkspaceValidator */
final readonly class WorkspaceStore
{
    public function __construct(private WorkspaceValidator $validator, private SourceStore $sources) {}

    /** @return array{revision:?string,workspace:?Workspace} */
    public function read(string $owner): array
    {
        $row = DB::table('aldente_workspaces')->where('owner', $owner)->first();

        if (! $row) {
            return ['revision' => null, 'workspace' => null];
        }
        if (! is_string($row->revision)) {
            throw new WorkspaceStorageException('Missing revision');
        }

        return ['revision' => $row->revision, 'workspace' => $this->validator->stored($row->payload)];
    }

    public function save(string $owner, ?string $base, string $json): string
    {
        if (strlen($json) > 4194304) {
            throw new InvalidWorkspace('Workspace exceeds 4 MiB.');
        }
        $existing = $this->read($owner);
        if ($base !== $existing['revision']) {
            throw new WorkspaceConflict;
        }
        $payload = json_decode($json, false, 64, JSON_THROW_ON_ERROR);
        $this->validator->check($payload, $existing['workspace']);

        return $this->sources->withCatalog(function () use ($owner, $base, $json): string {
            $revision = (string) Str::uuid();
            $data = ['revision' => $revision, 'payload' => $json, 'updated_at' => now()];
            // Compare again at write time. Concurrent first writers contend on the primary key.
            if ($base !== null) {
                $written = DB::table('aldente_workspaces')->where('owner', $owner)->where('revision', $base)->update($data);
                if ($written !== 1) {
                    throw new WorkspaceConflict;
                }
            } else {
                try {
                    DB::table('aldente_workspaces')->insert(['owner' => $owner] + $data);
                } catch (UniqueConstraintViolationException) {
                    throw new WorkspaceConflict;
                }
            }

            return $revision;
        });
    }
}
