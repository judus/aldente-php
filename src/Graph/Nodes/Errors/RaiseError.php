<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Errors;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\UI;

final class RaiseError implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create('raise_error', category: 'Errors', controls: [new UI\TextInput('message', 'Something went wrong', connectable: true)]);
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        throw new \RuntimeException($context->getString('message'));
    }
}
