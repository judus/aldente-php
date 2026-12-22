<?php

declare(strict_types=1);

namespace Werft\Graph;

final class Text implements NodeInterface
{
    public static function getSchema(): NodeSchemaInterface
    {
        return NodeSchema::create(
            id: 'text',
            name: 'Text',
            category: 'Text',
            inputs: [],
            controls: [new UI\TextInput('text', '')],
            outputs: [new Output('result', 'string')],
        );
    }

    public function execute(string $text): NodeResultInterface
    {
        return NodeResult::create(['result' => $text]);
    }
}
