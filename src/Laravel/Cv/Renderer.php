<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Cv;

use Dompdf\Dompdf;
use Dompdf\Options;
use Maduser\Aldente\Graph\PdfDocument;
use Maduser\Aldente\Laravel\Exceptions\InvalidEdition;

/** A4 proof for the selected excerpts. Never interpret source or model text as markup. */
final class Renderer
{
    public function render(SourceBook $book, Selection $pick): Proof
    {
        $font = $pick->font;
        $margin = $pick->margin;
        $style = <<<CSS
@page { margin: {$margin}pt; }
body { font: {$font}pt "DejaVu Sans"; line-height: 1.4; color:#193044; margin:0; overflow-wrap: break-word; }
h1,h2,h3,p {margin:0;}
h1 {font-size:27pt; letter-spacing:-.6pt;}
header {border-top:4pt solid #08746f; padding:12pt 0 19pt;}
header div {font-size:14pt; color:#08746f;}
header p {color:#405b70; margin-top:4pt;}
h2 {font-size:10pt; text-transform:uppercase; letter-spacing:1.6pt; color:#08746f; border-bottom:.8pt solid #a1bbbf; padding-bottom:4pt; margin:16pt 0 8pt;page-break-after:avoid;}
h3 {font-size:12pt; margin:0 0 2pt;}
section {page-break-inside:avoid;margin-bottom:11pt;}
CSS;
        $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>'.$style.'</style></head><body><header><h1>'.self::e($book->name).'</h1><div>'.self::e($book->title).'</div><p>'.self::e($book->contact).'</p></header>';
        $html .= '<p>'.self::e(implode(' ', $book->profiles[$pick->profile])).'</p><h2>Selected projects</h2>';
        foreach ($pick->projects as $id) {
            $entry = $book->choices[$id];
            $html .= self::block($entry['name'], $entry['text']);
        }
        if ($pick->employment) {
            $html .= '<h2>Employment</h2>';
        }
        foreach ($book->jobs as $id => $job) {
            if (! in_array($id, $pick->employment, true)) {
                continue;
            }
            $html .= self::block($job['role'], implode(' ', $job['lines']), $job['details']);
        }
        $options = new Options;
        $options->setIsRemoteEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setIsPhpEnabled(false);
        $pdf = new Dompdf($options);
        $pdf->setPaper('a4');
        $pdf->loadHtml($html.'</body></html>', 'UTF-8');
        $pdf->render();
        $pages = $pdf->getCanvas()->get_page_count();
        $bytes = $pdf->output();
        if ($pages < 1) {
            throw new InvalidEdition('Could not measure the proof.');
        }

        return new Proof(new PdfDocument($bytes), $pages);
    }

    private static function block(string $title, string $body, string $details = ''): string
    {
        return '<section><h3>'.self::e($title).'</h3>'.($details !== '' ? '<div style="color:#08746f;font-size:9pt;margin-bottom:3pt">'.self::e($details).'</div>' : '').'<p>'.self::e($body).'</p></section>';
    }

    private static function e(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
