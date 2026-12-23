<?php

declare(strict_types=1);

namespace Werft\Laravel\Nodes;

use Werft\Graph\ExecutionContextInterface;
use Werft\Graph\Input;
use Werft\Graph\NodeSchema;
use Werft\Graph\PdfDocument;

final readonly class SavePdf extends SaveFile
{
    protected const string REQUIRED_SUFFIX = '.pdf';

    public static function getSchema(): NodeSchema
    {
        return self::schema('save_pdf', 'Save PDF', 'pdf', new Input('pdf', PdfDocument::class, 'PDF'));
    }

    public function execute(ExecutionContextInterface $context): array
    {
        return ['path' => $this->writer->pdf($context, $context->getObject('pdf', PdfDocument::class))];
    }
}
