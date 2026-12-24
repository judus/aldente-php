<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Text;

use Maduser\Aldente\Graph\ExecutionContextInterface;
use Maduser\Aldente\Graph\Input;
use Maduser\Aldente\Graph\NodeInterface;
use Maduser\Aldente\Graph\NodeSchema;
use Maduser\Aldente\Graph\Output;
use Maduser\Aldente\UI;

final class ChangeCase implements NodeInterface
{
    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create(
            id: 'case',
            name: 'Change case',
            category: 'Text',
            inputs: [new Input('text', 'string')],
            controls: [new UI\Toggle('uppercase', default: true)],
            outputs: [new Output('result', 'string')],
        );
    }

    public function execute(ExecutionContextInterface $context): array
    {
        $text = $context->getString('text');

        return ['result' => $context->getBool('uppercase') ? mb_strtoupper($text, 'UTF-8') : mb_strtolower($text, 'UTF-8')];
    }
}
