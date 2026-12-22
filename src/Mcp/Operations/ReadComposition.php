<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp\Operations;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Werft\Laravel\Mcp\Arguments;
use Werft\Laravel\Mcp\Operation;
use Werft\Laravel\Workspace\Identity;
use Werft\Laravel\Workspace\WorkspaceStore;

final class ReadComposition extends Operation
{
    protected string $name = 'read_composition';

    protected string $description = 'Read a reusable bundle by its published entry ID.';

    public function inputs(JsonSchema $s): array
    {
        return ['entry' => $s->string()->format('uuid')->required()];
    }

    public function outputs(JsonSchema $s): array
    {
        return ['release' => $s->object()->required()];
    }

    public function execute(Arguments $args, Identity $actor): array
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
