<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp\Tools\Workflows;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Werft\Graph\Compilation\Compiler;
use Werft\Laravel\Exceptions\InvalidWorkspace;
use Werft\Laravel\Execution\RunQueue;
use Werft\Laravel\Mcp\AgentException;
use Werft\Laravel\Mcp\Arguments;
use Werft\Laravel\Mcp\WerftTool;
use Werft\Laravel\Workspace\Identity;
use Werft\Laravel\Workspace\WorkflowLibrary;
use Werft\Laravel\Workspace\WorkspaceStore;

final class ValidateWorkflow extends WerftTool
{
    protected string $name = 'validate_workflow';

    protected string $description = 'Compile a document or saved ID. Include inputs (even {}) for queue preflight.';

    public function schema(JsonSchema $s): array
    {
        return ['id' => $s->string()->format('uuid'), 'document' => $s->object(), 'inputs' => $s->object()];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['interface' => $s->object()->required(), 'bound' => $s->boolean()->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        if ($args->has('id') === $args->has('document')) {
            throw new AgentException(
                'INVALID_ARGUMENTS',
                'Expected one graph.',
                'Supply either id or document.',
                'tools.validate_workflow',
            );
        }
        if ($args->has('id')) {
            $space = app(WorkspaceStore::class)->read($actor->owner)['workspace'];
            $document = app(WorkflowLibrary::class)->file($space, $args->string('id'))->saved ?? throw new InvalidWorkspace('Save this draft before checking the interface.');
        } else {
            $document = $args->object('document');
        }
        $bound = $args->has('inputs');
        $plan = $bound ? app(RunQueue::class)->prepare($document, $args->object('inputs')) : app(Compiler::class)->compile($document);

        return ['interface' => $plan->schema(), 'bound' => $bound];
    }
}
