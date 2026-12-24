<?php

declare(strict_types=1);

namespace Werft\Graph\Nodes\Values;

use Werft\Graph\ExecutionContextInterface;
use Werft\Graph\NodeInterface;
use Werft\Graph\NodeSchema;
use Werft\Graph\Output;
use Werft\Graph\UI;

final class Text implements NodeInterface
{
    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create(
            id: 'text',
            category: 'Text',
            controls: [new UI\TextInput('text', default: 'Hello Werft', maxLength: UI\TextInput::MAX_LENGTH)],
            outputs: [new Output('result', 'string')],
        );
    }

    public function execute(ExecutionContextInterface $context): array
    {
        return ['result' => $context->getString('text')];
    }
}
