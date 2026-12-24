<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Text;

use Maduser\Aldente\Graph\ExecutionContextInterface;
use Maduser\Aldente\Graph\Input;
use Maduser\Aldente\Graph\NodeInterface;
use Maduser\Aldente\Graph\NodeSchema;
use Maduser\Aldente\Graph\Output;
use Maduser\Aldente\UI;

final class Join implements NodeInterface
{
    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create(
            id: 'join',
            name: 'Join text',
            category: 'Text',
            inputs: [new Input('first', 'string'), new Input('second', 'string')],
            controls: [new UI\TextInput('separator', default: ' ')],
            outputs: [new Output('result', 'string')],
        );
    }

    public function execute(ExecutionContextInterface $context): array
    {
        return ['result' => $context->getString('first').$context->getString('separator').$context->getString('second')];
    }
}
