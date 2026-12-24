<?php

declare(strict_types=1);

namespace Werft\Graph\Nodes\Errors;

use Werft\Graph as G;

final class FailWorkflow implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create('fail_workflow', category: 'Errors', inputs: [new G\Input('error', G\NodeError::class)]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $error = $context->getObject('error', G\NodeError::class);
        throw new G\Exceptions\WorkflowFailed('Workflow failed at '.$error->nodeId, previous: $error->exception);
    }
}
