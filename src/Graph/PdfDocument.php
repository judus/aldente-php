<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

use Maduser\Aldente\Graph\Exceptions\InvalidPdf;

/** Opaque PDF bytes. Only the viewer parses document contents. */
final readonly class PdfDocument
{
    public function __construct(public string $bytes)
    {
        if (! str_starts_with($bytes, '%PDF-') || ! str_ends_with(rtrim($bytes, " \t\r\n\f"), '%%EOF')) {
            throw new InvalidPdf('Expected a complete PDF with a header and end marker.');
        }
    }

    public static function output(string $name = 'pdf'): Output
    {
        return new Output($name, self::class, 'PDF', preview: static fn (self $pdf): string => 'PDF · '.strlen($pdf->bytes).' bytes');
    }
}
