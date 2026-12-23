<?php

declare(strict_types=1);

namespace Werft\Laravel\Nodes;

use Werft\Graph\ExecutionContextInterface;
use Werft\Graph\Input;
use Werft\Graph\NodeInterface;
use Werft\Graph\NodeSchema;
use Werft\Graph\PdfDocument;
use Werft\Graph\UI\Toggle;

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
