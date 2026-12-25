<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Documents;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Documents\Attachments;

final readonly class Documents implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'document_collection', name: 'Document Collection', category: 'Documents',
            inputs: [new G\Input('first', Attachments::class), new G\Input('second', Attachments::class)],
            outputs: [new G\Output('attachments', Attachments::class)],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return [
            'attachments' => new Attachments([...$context->getObject('first', Attachments::class)->files, ...$context->getObject('second', Attachments::class)->files]),
        ];
    }
}
