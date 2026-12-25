<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Cv;

use Maduser\Aldente\Graph\PdfDocument;

final readonly class Proof
{
    public function __construct(public PdfDocument $pdf, public int $pages) {}
}
