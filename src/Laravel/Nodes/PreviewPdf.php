<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes;

use Maduser\Aldente\Graph\ExecutionContextInterface;
use Maduser\Aldente\Graph\Input;
use Maduser\Aldente\Graph\NodeInterface;
use Maduser\Aldente\Graph\NodeSchema;
use Maduser\Aldente\Graph\PdfDocument;
use Maduser\Aldente\UI\Toggle;

final class PreviewPdf implements NodeInterface
{
    public static function getSchema(): NodeSchema
    {
        return NodeSchema::create('preview_pdf', name: 'Preview PDF', category: 'Results',
            inputs: [new Input('document', PdfDocument::class, 'PDF')],
            controls: [new Toggle('pause', true, 'Wait for review')],
            outputs: [PdfDocument::output()]);
    }

    public function execute(ExecutionContextInterface $context): array
    {
        return ['pdf' => $context->getObject('document', PdfDocument::class)];
    }
}
