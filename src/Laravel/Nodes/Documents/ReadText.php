<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Documents;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Documents\Sources;
use Maduser\Aldente\UI;

final readonly class ReadText implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'read_text', name: 'Read Text File', category: 'Documents',
            controls: [new UI\LineInput('path', '', connectable: true, maxLength: 2048)],
            outputs: [new G\Output('text', 'string')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['text' => Sources::text(Sources::file($context->getString('path')))];
    }
}
