<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Compositions;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Workspace\Identity;
use Maduser\Aldente\Laravel\Workspace\WorkspaceStore;

final class ReadComposition extends AldenteTool
{
    protected string $name = 'read_composition';

    protected string $description = 'Read a reusable bundle by its published entry ID.';

    public function schema(JsonSchema $s): array
    {
        return ['entry' => $s->string()->format('uuid')->required()];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['release' => $s->object()->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $state = app(WorkspaceStore::class)->read($actor->owner);
        $space = $state['workspace'];
        foreach ($space->releases ?? [] as $release) {
            if ($release->entry === $args->string('entry')) {
                return ['release' => $release];
            }
        }
        abort(404);
    }
}
