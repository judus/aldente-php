<?php

declare(strict_types=1);

namespace Werft\Graph;

final class ChangeCase implements NodeInterface
{
    public static function getSchema(): NodeSchemaInterface
    {
        return NodeSchema::create(
            id: 'case',
            name: 'Change case',
            category: 'Text',
            inputs: [new Input('text', 'string')],
            controls: [new UI\Toggle('uppercase', true)],
            outputs: [new Output('result', 'string')],
        );
    }

    public function execute(string $text, bool $uppercase): NodeResultInterface
    {
        return NodeResult::create(['result' => $uppercase ? mb_strtoupper($text, 'UTF-8') : mb_strtolower($text, 'UTF-8')]);
    }
}
