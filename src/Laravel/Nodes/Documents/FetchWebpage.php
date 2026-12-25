<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Documents;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Documents\Sources;
use Maduser\Aldente\UI;

final readonly class FetchWebpage implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'fetch_webpage', name: 'Fetch Webpage', category: 'Documents',
            controls: [new UI\LineInput('url', '', connectable: true, maxLength: 2048)],
            outputs: [new G\Output('text', 'string')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['text' => Sources::fetch($context->getString('url'))];
    }
}
