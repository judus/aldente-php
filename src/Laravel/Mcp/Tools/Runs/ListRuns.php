<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Runs;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Execution\Run;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Workspace\Identity;

final class ListRuns extends AldenteTool
{
    protected string $name = 'list_runs';

    protected string $description = 'Show the newest 25 runs first, optionally filtered by workflow ID.';

    public function schema(JsonSchema $s): array
    {
        return ['workflow' => $s->string()->format('uuid'), 'offset' => $s->integer()->min(0)->max(2147483647)];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['items' => $s->array()->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $query = Run::query()->where('owner', $actor->owner);
        if ($args->has('workflow')) {
            $query->where('workflow', $args->string('workflow'));
        }

        $query->orderByDesc('id')->offset($args->number('offset'))->limit(25);

        return ['items' => $query->get()->map(fn (Run $run) => $run->summary())->all()];
    }
}
