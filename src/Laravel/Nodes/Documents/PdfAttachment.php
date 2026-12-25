<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Documents;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Documents\Attachments;

final readonly class PdfAttachment implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'pdf_attachment', name: 'Attach PDF', category: 'Documents',
            inputs: [new G\Input('pdf', G\PdfDocument::class)],
            outputs: [new G\Output('attachments', Attachments::class)],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['attachments' => Attachments::pdf($context->getObject('pdf', G\PdfDocument::class))];
    }
}
