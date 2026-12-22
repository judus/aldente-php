<?php

declare(strict_types=1);

namespace Werft\Graph;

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
