<?php

declare(strict_types=1);

namespace Werft\Graph\Nodes\Errors;

use Werft\Graph as G;

final class RaiseError implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create('raise_error', category: 'Errors', controls: [new G\UI\TextInput('message', 'Something went wrong', connectable: true)]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        throw new \RuntimeException($context->getString('message'));
    }
}
