<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Results;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Maduser\Aldente\Laravel\Exceptions\ResultStorageException;

/**
 * @property string $uuid
 * @property string $owner
 * @property string $run
 * @property string $workflow
 * @property string $node
 * @property string $path
 * @property string $recovery
 * @property Carbon $created_at
 */
final class StoredResult extends Model
{
    protected $table = 'aldente_results';

    protected $guarded = [];

    public const UPDATED_AT = null;

    public static function companion(string $path): string
    {
        return dirname($path).'/'.pathinfo($path, PATHINFO_FILENAME).'.aldente.json';
    }

    /** Reject symlinks in every component, including missing or replaced files. */
    public static function localPath(string $path): string
    {
        if (! str_starts_with($path, 'aldente/results/') || str_contains($path, '\\') || str_contains($path, "\0")) {
            throw new ResultStorageException('Invalid result path');
        }
        $dir = rtrim(Storage::disk('local')->path(''), '/');
        foreach (explode('/', $path) as $part) {
            $dir .= '/'.$part;
            if (in_array($part, ['', '.', '..'], true) || is_link($dir)) {
                throw new ResultStorageException('Invalid result location');
            }
        }

        return $dir;
    }

    public function file(bool $sidecar = false): ?string
    {
        if ($sidecar && $this->recovery !== 'sidecar') {
            return null;
        }
        $path = self::localPath($sidecar ? self::companion($this->path) : $this->path);

        return is_file($path) ? $path : null;
    }

    /** @return array<string,mixed> */
    public function describe(): array
    {
        $file = $this->file();
        $bytes = $file !== null ? filesize($file) : null;
        if ($bytes === false) {
            throw new ResultStorageException('Cannot read result size');
        }

        return [
            'id' => $this->uuid, 'workflow' => $this->workflow, 'node' => $this->node, 'path' => $this->path,
            'created' => $this->created_at->toISOString(), 'bytes' => $bytes, 'recovery' => $this->recovery,
            'sidecar' => $this->file(true) !== null,
        ];
    }
}
