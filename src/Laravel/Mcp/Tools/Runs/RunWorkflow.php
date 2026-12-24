<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Runs;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Execution\RunQueue;
use Maduser\Aldente\Laravel\Mcp\Ability;
use Maduser\Aldente\Laravel\Mcp\AgentException;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Workspace\Identity;
use Maduser\Aldente\Laravel\Workspace\WorkflowLibrary;

final class RunWorkflow extends AldenteTool
{
    protected string $name = 'run_workflow';

    protected string $description = 'Queue a saved snapshot and return run IDs. Real side effects. No automatic retry.';

    protected array $abilities = [Ability::Run];

    protected bool $readOnly = false;

    protected bool $destructive = true;

    public function schema(JsonSchema $s): array
    {
        return [
            'id' => $s->string()->format('uuid')->required(),
            'revision' => $s->string()->format('uuid')->required(),
            'inputs' => $s->object(),
            'breakpoints' => $s->object(),
            'copies' => $s->integer()->min(1)->max(20),
            'exceptions' => $s->string()->enum(['never', 'unhandled', 'all']),
            'priority' => $s->string()->enum(['normal', 'next']),
        ];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['runs' => $s->array()->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $library = app(WorkflowLibrary::class);
        $file = $library->file($library->snapshot($actor->owner, $args->string('revision')), $args->string('id'));
        if (! $file->saved) {
            throw new AgentException(
                'UNSAVED_WORKFLOW',
                'Only a draft exists.',
                'Save this workflow in Studio or create a saved copy.',
                'workflows.editing',
            );
        }

        return ['runs' => app(RunQueue::class)->submit(
            $actor->owner,
            $actor->actor,
            $file->id,
            $file->name,
            $file->saved,
            $args->object('inputs'),
            $args->object('breakpoints'),
            $args->number('copies', 1),
            $args->optional('priority') === 'next',
            exceptions: $args->optional('exceptions') ?? 'never',
        )];
    }
}
