<?php

declare(strict_types=1);

use Maduser\Aldente\Graph\Exceptions\InvalidPdf;
use Maduser\Aldente\Graph\PdfDocument;
use PHPUnit\Framework\TestCase;

final class PdfDocumentTest extends TestCase
{
    public function test_binary_bytes_stay_out_of_inspection(): void
    {
        $bytes = "%PDF-1.7\n\xff\x00\n%%EOF\n";
        $pdf = new PdfDocument($bytes);
        self::assertSame($bytes, $pdf->bytes);
        self::assertSame('PDF · '.strlen($bytes).' bytes', PdfDocument::output()->present($pdf, 'render'));
    }

    public function test_truncated_document_is_rejected(): void
    {
        $this->expectException(InvalidPdf::class);
        new PdfDocument("%PDF-1.7\n");
    }
}
