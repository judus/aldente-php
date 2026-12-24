<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp\Tools\Runs;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Werft\Laravel\Execution\Run;
use Werft\Laravel\Execution\RunControl;
use Werft\Laravel\Mcp\Ability;
use Werft\Laravel\Mcp\AgentException;
use Werft\Laravel\Mcp\Arguments;
use Werft\Laravel\Mcp\WerftTool;
use Werft\Laravel\Workspace\Identity;

final class ControlRun extends WerftTool
{
    protected string $name = 'control_run';

    protected string $description = 'Pause, resume, step, cancel or adjust one breakpoint. Changes are cooperative.';

    protected array $abilities = [Ability::Run];

    protected bool $readOnly = false;

    protected bool $destructive = true;

    public function schema(JsonSchema $s): array
    {
        return [
            'id' => $s->string()->format('uuid')->required(),
            'action' => $s->string()->enum(['pause', 'step', 'resume', 'cancel', 'breakpoints'])->required(),
            'node' => $s->string()->min(1),
            'phase' => $s->string()->enum(['before', 'after', 'off']),
        ];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['run' => $s->object()->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $run = Run::query()->where('owner', $actor->owner)->where('uuid', $args->string('id'))->firstOrFail();
        $action = $args->string('action');
        $point = $action === 'breakpoints';
        if ($point !== $args->has('node') || $point !== $args->has('phase')) {
            throw new AgentException(
                'INVALID_BREAKPOINT',
                'Breakpoint fields do not match the action.',
                'Supply both node and phase only for breakpoints.',
                'runs.debugging',
            );
        }
        app(RunControl::class)->apply($run, $action, $args->optional('node'), $args->optional('phase'));

        return ['run' => $run->refresh()->summary()];
    }
}
