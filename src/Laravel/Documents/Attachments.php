<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Documents;

use Laravel\Ai\Files\Base64Document;
use Laravel\Ai\Files\Base64Image;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\Image;
use Maduser\Aldente\Graph\PdfDocument;
use Maduser\Aldente\Laravel\Exceptions\InvalidDocumentSource;
use Symfony\Component\Process\Process;

final readonly class Attachments
{
    /** @param list<Base64Document|Base64Image> $files */
    public function __construct(public array $files)
    {
        if (count($files) > 12 || array_sum(array_map(static fn (Base64Document|Base64Image $f): int => strlen($f->content()), $files)) > 16777216) {
            throw new InvalidDocumentSource('Limit the collection to 12 attachments and 16 MiB.');
        }
    }

    public static function pdf(PdfDocument $pdf, string $filename = 'document.pdf'): self
    {
        return new self([Document::fromString($pdf->bytes, 'application/pdf')->as($filename)]);
    }

    public static function pageCount(PdfDocument $pdf): int
    {
        $count = self::convert(['pdfinfo', '-'], $pdf);
        if (! preg_match('/^Pages:\s+(\d+)/m', $count, $m) || (int) $m[1] < 1) {
            throw new InvalidDocumentSource('Could not measure PDF pages.');
        }

        return (int) $m[1];
    }

    public static function pages(PdfDocument $pdf): self
    {
        $pages = self::pageCount($pdf);
        if ($pages > 12) {
            throw new InvalidDocumentSource('Rasterize between one and twelve PDF pages.');
        }
        $files = [];
        for ($i = 1; $i <= $pages; $i++) {
            $bytes = self::convert(['pdftoppm', '-singlefile', '-scale-to', '1200', '-png', '-f', (string) $i, '-'], $pdf);
            if (! str_starts_with($bytes, "\x89PNG")) {
                throw new InvalidDocumentSource('Expected PNG output from Poppler.');
            }
            $files[] = Image::fromBase64(base64_encode($bytes), 'image/png');
        }

        return new self($files);
    }

    /** @param list<string> $command */
    private static function convert(array $command, PdfDocument $pdf): string
    {
        $process = new Process($command, input: $pdf->bytes, timeout: 15);
        $buffer = '';
        $process->run(static function (string $type, string $chunk) use (&$buffer, $process): void {
            if ($type === Process::OUT) {
                $buffer .= $chunk;
            }
            if (strlen($buffer) > 4194304) {
                $process->stop(0);
                throw new InvalidDocumentSource('Converted page exceeds 4 MiB.');
            }
        });
        if (! $process->isSuccessful()) {
            throw new InvalidDocumentSource('Install Poppler and provide a readable unencrypted PDF.');
        }

        return $buffer;
    }

    public static function extract(PdfDocument $pdf): string
    {
        return Sources::text(self::convert(['pdftotext', '-enc', 'UTF-8', '-', '-'], $pdf));
    }
}
