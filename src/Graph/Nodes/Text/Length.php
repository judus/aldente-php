<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Text;

use Maduser\Aldente\Graph\ExecutionContextInterface;
use Maduser\Aldente\Graph\Input;
use Maduser\Aldente\Graph\NodeInterface;
use Maduser\Aldente\Graph\NodeSchema;
use Maduser\Aldente\Graph\Output;

final class Length implements NodeInterface
{
    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create(
            id: 'length',
            name: 'Text length',
            category: 'Text',
            inputs: [new Input('text', 'string')],
            outputs: [new Output('result', 'int')],
        );
    }

    public function execute(ExecutionContextInterface $context): array
    {
        return ['result' => mb_strlen($context->getString('text'), 'UTF-8')];
    }
}
