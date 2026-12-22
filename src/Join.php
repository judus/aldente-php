<?php

declare(strict_types=1);

namespace Werft\Graph;

final class Join implements NodeInterface
{
    public static function getSchema(): NodeSchemaInterface
    {
        return NodeSchema::create(
            id: 'join',
            name: 'Join text',
            category: 'Text',
            inputs: [new Input('first', 'string'), new Input('second', 'string')],
            controls: [new UI\TextInput('separator', ' ')],
            outputs: [new Output('result', 'string')],
        );
    }

    public function execute(string $first, string $second, string $separator): NodeResultInterface
    {
        return NodeResult::create(['result' => $first.$separator.$second]);
    }
}
