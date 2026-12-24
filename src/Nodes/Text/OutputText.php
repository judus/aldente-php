<?php

declare(strict_types=1);

namespace Werft\Graph\Nodes\Text;

use Werft\Graph\ExecutionContextInterface;
use Werft\Graph\Input;
use Werft\Graph\NodeInterface;
use Werft\Graph\NodeSchema;
use Werft\Graph\Output;

final class OutputText implements NodeInterface
{
    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create('output_text', category: 'Results', inputs: [new Input('text', 'string')], outputs: [new Output('result', 'string')]);
    }

    public function execute(ExecutionContextInterface $context): array
    {
        return ['result' => $context->getString('text')];
    }
}
