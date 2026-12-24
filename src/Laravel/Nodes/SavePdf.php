<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes;

use Maduser\Aldente\Graph\ExecutionContextInterface;
use Maduser\Aldente\Graph\Input;
use Maduser\Aldente\Graph\NodeSchema;
use Maduser\Aldente\Graph\PdfDocument;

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
