<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Workflows;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Graph\Compilation\Compiler;
use Maduser\Aldente\Laravel\Exceptions\InvalidWorkspace;
use Maduser\Aldente\Laravel\Execution\RunQueue;
use Maduser\Aldente\Laravel\Mcp\AgentException;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Workspace\Identity;
use Maduser\Aldente\Laravel\Workspace\WorkflowLibrary;
use Maduser\Aldente\Laravel\Workspace\WorkspaceStore;

final class ValidateWorkflow extends AldenteTool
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
