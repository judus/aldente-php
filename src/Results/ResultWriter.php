<?php

declare(strict_types=1);

namespace Werft\Laravel\Results;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;
use Werft\Graph\ExecutionContextInterface;
use Werft\Laravel\Exceptions\ResultStorageException;
use Werft\Laravel\Execution\Run;

/** Scoped to the worker invocation. Only explicit save nodes create files. */
final readonly class ResultWriter
{
    public function __construct(private Run $run, private string $workflowJson) {}

    public function text(ExecutionContextInterface $context, string $text): string
    {
        return $this->save($context, $text);
    }

    public function png(ExecutionContextInterface $context, \GdImage $image): string
    {
        $stream = fopen('php://temp', 'w+b');
        if (! $stream) {
            throw new ResultStorageException('Cannot allocate image stream');
        }
        try {
            if (! imagepng($image, $stream) || ! rewind($stream)) {
                throw new ResultStorageException('Failed to encode PNG');
            }
            $bytes = stream_get_contents($stream);
            if ($bytes === false || ! str_ends_with($bytes, "\0\0\0\0IEND\xaeB\x60\x82")) {
                throw new ResultStorageException('Incomplete PNG');
            }
        } finally {
            fclose($stream);
        }
        if ($context->getString('workflow') === 'embedded') {
            // json_encode emits ASCII escapes, so a PNG tEXt chunk preserves Unicode.
            $data = "werft.workflow\0".$this->workflowJson;
            $chunk = pack('N', strlen($data)).'tEXt'.$data.pack('N', crc32('tEXt'.$data));
            $bytes = substr($bytes, 0, -12).$chunk.substr($bytes, -12);
        }

        return $this->save($context, $bytes);
    }

    private function save(ExecutionContextInterface $context, string $contents): string
    {
        $uuid = (string) Str::uuid();
        $name = ResultPath::render($context->getString('filename'), now(), $uuid);
        $path = ResultPath::relative($this->run->owner, $name);
        $dir = dirname($path);
        $recovery = $context->getString('workflow');
        $disk = Storage::disk('local');
        StoredResult::localPath($dir);
        if (! $disk->makeDirectory($dir)) {
            throw new ResultStorageException('Cannot create results folder');
        }
        $lock = fopen($disk->path('werft/.results.lock'), 'c');
        if (! $lock) {
            throw new ResultStorageException('Cannot open results lock');
        }
        try {
            if (! flock($lock, LOCK_EX)) {
                throw new ResultStorageException('Cannot lock results folder');
            }

            return $this->replace($context->nodeId(), $uuid, $path, $recovery, $contents);
        } finally {
            fclose($lock);
        }
    }

    /** Stage both files before replacing either. A previous run must never point at a later run's bytes. */
    private function replace(string $node, string $uuid, string $path, string $recovery, string $contents): string
    {
        $disk = Storage::disk('local');
        $previous = StoredResult::query()->where('owner', $this->run->owner)->where('path', $path)->first();
        $files = [$path => $contents];
        if ($recovery === 'sidecar' || $previous?->recovery === 'sidecar') {
            $sidecar = StoredResult::companion($path);
            if ($previous?->recovery !== 'sidecar' && file_exists(StoredResult::localPath($sidecar))) {
                throw new ResultStorageException('Another result already owns this workflow sidecar.');
            }
            $files[$sidecar] = $recovery === 'sidecar' ? $this->workflowJson : null;
        }
        $staged = $backups = $published = [];
        try {
            foreach ($files as $file => $bytes) {
                $target = StoredResult::localPath($file);
                if (is_file($target)) {
                    $backup = $target.'.'.$uuid.'.bak';
                    if (! link($target, $backup)) {
                        throw new ResultStorageException('Cannot preserve previous result during replacement');
                    }
                    $backups[$target] = $backup;
                }
                if ($bytes === null) {
                    continue;
                }
                $temp = dirname($file).'/.'.$uuid.'.'.count($staged);
                $staged[$target] = StoredResult::localPath($temp);
                if (! $disk->put($temp, $bytes, 'private') || $disk->size($temp) !== strlen($bytes)) {
                    throw new ResultStorageException('Cannot stage result');
                }
            }
            DB::transaction(function () use ($uuid, $node, $path, $recovery, $previous, $files, $staged, &$published) {
                $previous?->delete();
                StoredResult::query()->create(compact('uuid', 'path', 'recovery', 'node') + [
                    'owner' => $this->run->owner, 'run' => $this->run->uuid, 'workflow' => $this->run->name,
                ]);
                foreach ($files as $file => $bytes) {
                    $target = StoredResult::localPath($file);
                    if ($bytes === null) {
                        if (! is_file($target)) {
                            continue;
                        }
                        if (! unlink($target)) {
                            throw new ResultStorageException('Cannot remove outdated sidecar');
                        }
                    } elseif (! rename($staged[$target], $target)) {
                        throw new ResultStorageException('Cannot replace result');
                    }
                    $published[] = $target;
                }
            });
        } catch (Throwable $error) {
            foreach ($published as $target) {
                if (isset($backups[$target])) {
                    $backup = $backups[$target];
                    unset($backups[$target]);
                    if (! rename($backup, $target)) {
                        throw new ResultStorageException('Cannot restore previous result', previous: $error);
                    }
                } elseif (! unlink($target)) {
                    throw new ResultStorageException('Cannot remove incomplete result', previous: $error);
                }
            }
            throw $error;
        } finally {
            foreach ([...array_values($staged), ...array_values($backups)] as $tmp) {
                if (is_file($tmp) && ! unlink($tmp)) {
                    throw new ResultStorageException('Cannot clean staged result');
                }
            }
        }

        return $path;
    }
}
