<?php

declare(strict_types=1);

namespace Werft\Laravel\Nodes;

use Psr\Log\LoggerInterface;
use Werft\Graph as G;

final readonly class LogError implements G\NodeInterface
{
    public function __construct(private LoggerInterface $logger) {}

    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create('log_error', category: 'Errors', inputs: [new G\Input('error', G\NodeError::class)], outputs: [new G\Output('error', G\NodeError::class)]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $error = $context->getObject('error', G\NodeError::class);
        $this->logger->error('Workflow node failed', ['node' => $error->nodeId, 'type' => $error->nodeType, 'exception' => $error->exception]);

        return ['error' => $error];
    }
}
