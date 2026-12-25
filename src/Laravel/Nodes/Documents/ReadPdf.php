<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Documents;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Documents\Sources;
use Maduser\Aldente\UI;

final readonly class ReadPdf implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'read_pdf', name: 'Read PDF', category: 'Documents',
            controls: [new UI\LineInput('path', '', connectable: true, maxLength: 2048)],
            outputs: [G\PdfDocument::output()],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        return ['pdf' => new G\PdfDocument(Sources::file($context->getString('path')))];
    }
}
