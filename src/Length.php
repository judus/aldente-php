<?php

declare(strict_types=1);

namespace Werft\Graph;

final class Length implements NodeInterface
{
    public static function getSchema(): NodeSchemaInterface
    {
        return NodeSchema::create(
            id: 'length',
            name: 'Text length',
            category: 'Text',
            inputs: [new Input('text', 'string')],
            controls: [],
            outputs: [new Output('result', 'int')],
        );
    }

    public function execute(string $text): NodeResultInterface
    {
        return NodeResult::create(['result' => mb_strlen($text, 'UTF-8')]);
    }
}
