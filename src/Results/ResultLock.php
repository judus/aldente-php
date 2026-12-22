<?php

declare(strict_types=1);

namespace Werft\Laravel\Results;

use Illuminate\Support\Facades\Storage;
use Werft\Laravel\Exceptions\ResultStorageException;

/** Synchronize the result index and the files it points to across worker and web processes. */
final class ResultLock
{
    /**
     * @template T
     *
     * @param  LOCK_SH|LOCK_EX  $mode
     * @param  callable(): T  $operation
     * @return T
     */
    public static function run(int $mode, callable $operation): mixed
    {
        $disk = Storage::disk('local');
        if (! is_dir($disk->path('werft')) && ! $disk->makeDirectory('werft')) {
            throw new ResultStorageException('Cannot create storage directory');
        }
        $lock = fopen($disk->path('werft/.results.lock'), 'c');
        if (! $lock) {
            throw new ResultStorageException('Cannot open results lock');
        }
        try {
            if (! flock($lock, $mode)) {
                throw new ResultStorageException('Cannot lock results folder');
            }

            return $operation();
        } finally {
            fclose($lock);
        }
    }
}
