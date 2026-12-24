<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Values;

use Maduser\Aldente\Graph\ExecutionContextInterface;
use Maduser\Aldente\Graph\NodeInterface;
use Maduser\Aldente\Graph\NodeSchema;
use Maduser\Aldente\Graph\Output;
use Maduser\Aldente\UI;

final class Text implements NodeInterface
{
    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create(
            id: 'text',
            category: 'Text',
            controls: [new UI\TextInput('text', default: 'Hello AlDente', maxLength: UI\TextInput::MAX_LENGTH)],
            outputs: [new Output('result', 'string')],
        );
    }

    public function execute(ExecutionContextInterface $context): array
    {
        return ['result' => $context->getString('text')];
    }
}
