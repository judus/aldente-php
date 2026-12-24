<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Nodes\Text;

use Maduser\Aldente\Graph\ExecutionContextInterface;
use Maduser\Aldente\Graph\Input;
use Maduser\Aldente\Graph\NodeInterface;
use Maduser\Aldente\Graph\NodeSchema;
use Maduser\Aldente\Graph\Output;

final class PreviewText implements NodeInterface
{
    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create('preview_text', category: 'Results', inputs: [new Input('text', 'string')], outputs: [new Output('result', 'string')]);
    }

    public function execute(ExecutionContextInterface $context): array
    {
        return ['result' => $context->getString('text')];
    }
}
