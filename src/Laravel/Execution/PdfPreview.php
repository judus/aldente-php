<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Execution;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Maduser\Aldente\Graph\PdfDocument;

/**
 * @property string $uuid
 * @property string $node
 * @property string $contents
 */
final class PdfPreview extends Model
{
    protected $table = 'aldente_pdf_previews';

    protected $primaryKey = 'uuid';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['run_id', 'contents'];

    protected function casts(): array
    {
        return ['contents' => 'encrypted'];
    }

    public static function capture(int $run, string $node, PdfDocument $document): void
    {
        self::query()->create(['uuid' => (string) Str::uuid(), 'run_id' => $run, 'node' => $node, 'contents' => $document->bytes]);
    }
}
