<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Documents;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Documents\Sources;
use Maduser\Aldente\UI;

final readonly class HttpGet implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'http_get', name: 'HTTP GET', category: 'Documents',
            controls: [new UI\LineInput('url', '', connectable: true, maxLength: 2048)],
            outputs: [new G\Output('body', 'string'), new G\Output('mime', 'string')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return Sources::get($context->getString('url'));
    }
}
