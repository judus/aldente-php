<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Errors;

use Maduser\Aldente\Graph as G;

final class ErrorDetails implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create('error_details', category: 'Errors', inputs: [new G\Input('error', G\NodeError::class)],
            outputs: [new G\Output('message', 'string'), new G\Output('exception', 'string'), new G\Output('node', 'string'), new G\Output('code', 'string'), new G\Output('error', G\NodeError::class)]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $error = $context->getObject('error', G\NodeError::class);

        return ['message' => $error->message, 'exception' => $error->exceptionClass, 'node' => $error->nodeId, 'code' => (string) $error->code, 'error' => $error];
    }
}
