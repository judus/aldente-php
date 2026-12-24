<?php

declare(strict_types=1);

namespace Werft\Graph\Nodes\Text;

use Werft\Graph\ExecutionContextInterface;
use Werft\Graph\Input;
use Werft\Graph\NodeInterface;
use Werft\Graph\NodeSchema;
use Werft\Graph\Output;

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
