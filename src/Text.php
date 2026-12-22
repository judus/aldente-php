<?php

declare(strict_types=1);

namespace Werft\Graph;

final class Text implements NodeInterface
{
    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create(
            id: 'text',
            category: 'Text',
            controls: [new UI\TextInput('text', default: 'Hello Werft')],
            outputs: [new Output('result', 'string')],
        );
    }

    public function execute(ExecutionContextInterface $context): array
    {
        return ['result' => $context->getString('text')];
    }
}
