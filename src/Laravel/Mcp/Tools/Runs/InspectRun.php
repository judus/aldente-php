<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Runs;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Execution\Run;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Workspace\Identity;

final class InspectRun extends AldenteTool
{
    protected string $name = 'inspect_run';

    protected string $description = 'Read status, outputs, trace and paused values. Check guidance after failures.';

    public function schema(JsonSchema $s): array
    {
        return ['id' => $s->string()->format('uuid')->required()];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['run' => $s->object()->required(), 'guidance' => $s->string()->min(1)];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $run = Run::query()->where('owner', $actor->owner)->where('uuid', $args->string('id'))->firstOrFail();
        $result = ['run' => $run->detail(true)];
        if (in_array($run->status, ['failed', 'completed_with_errors'], true)) {
            $result['guidance'] = 'Check trace and error for the failing node, then read get_documentation(topic="runs.debugging"). Check existing effects before rerunning.';
        }

        return $result;
    }
}
