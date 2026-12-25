<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Nodes\Cv;

use Maduser\Aldente\Graph as G;
use Maduser\Aldente\Laravel\Cv;
use Maduser\Aldente\Laravel\Documents\Attachments;

final readonly class MeasureProof implements G\NodeInterface
{
    public static function getSchema(): G\NodeSchema
    {
        return G\NodeSchema::create(
            id: 'cv_measure', name: 'CV · Measure proof', category: 'CV',
            inputs: [new G\Input('draft', Cv\Draft::class), new G\Input('pdf', G\PdfDocument::class)],
            outputs: [new G\Output('copy', Cv\ReviewCopy::class)],
        );
    }

    public function execute(G\ExecutionContextInterface $context): array
    {
        $draft = $context->getObject('draft', Cv\Draft::class);
        $pdf = $context->getObject('pdf', G\PdfDocument::class);

        return ['copy' => new Cv\ReviewCopy($draft, new Cv\Proof($pdf, Attachments::pageCount($pdf)))];
    }
}
