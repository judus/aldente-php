<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Documents;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Documents\Attachments;

final readonly class PdfText implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'pdf_text', name: 'Extract PDF Text', category: 'Documents',
            inputs: [new G\Input('pdf', G\PdfDocument::class)],
            outputs: [new G\Output('text', 'string')],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['text' => Attachments::extract($context->getObject('pdf', G\PdfDocument::class))];
    }
}
