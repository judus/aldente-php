<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maduser\Aldente\Graph\Compilation\Compiler;
use Maduser\Aldente\Graph\Exceptions\InvalidGraph;
use Maduser\Aldente\Laravel\Exceptions\ResultStorageException;
use Maduser\Aldente\Laravel\Nodes\SaveFile;
use Maduser\Aldente\Laravel\Results\ResultLock;
use Maduser\Aldente\Laravel\Results\ResultPath;
use Maduser\Aldente\Laravel\Results\StoredResult;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ResultController
{
    public function check(Request $request, Compiler $compiler): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        abort_if(strlen($request->getContent()) > 524288, 413);
        $owner = $request->attributes->getString('aldente.owner');
        try {
            $body = json_decode($request->getContent(), false, 64, JSON_THROW_ON_ERROR);
            if (! $body instanceof stdClass || ! ($body->inputs ?? null) instanceof stdClass) {
                throw new InvalidGraph('Expected workflow and inputs');
            }
            $plan = $compiler->compile($body->document ?? null);
            $overrides = [];
            foreach (get_object_vars($body->inputs) as $key => $value) {
                $slot = $plan->inputs[$key] ?? throw new InvalidGraph('Unknown workflow input');
                if ($slot->key === 'filename') {
                    $overrides[$slot->id] = $value;
                }
            }
            $targets = [];
            $now = now();
            foreach ($plan->steps as $id => $step) {
                if (! is_subclass_of($step->operation->class, SaveFile::class)) {
                    continue;
                }
                $pattern = $overrides[$id] ?? $step->values['filename'];
                if (! is_string($pattern)) {
                    throw new InvalidGraph('Expected a filename');
                }
                $name = $step->operation->class::target($pattern, $now, (string) Str::uuid());
                if (str_contains($pattern, '<UUID>')) {
                    continue;
                }
                $path = ResultPath::relative($owner, $name);
                $targets[] = ['name' => $name, 'exists' => is_file(StoredResult::localPath($path)), 'fixed' => ! str_contains($pattern, '<')];
            }

            return response()->json($targets);
        } catch (InvalidGraph|\JsonException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        }
    }

    public function index(Request $request): JsonResponse
    {
        $query = StoredResult::query()->where('owner', $request->attributes->getString('aldente.owner'));
        $cursor = $request->query('before');
        if ($cursor !== null) {
            if (! is_string($cursor) || ! ctype_digit($cursor)) {
                abort(422, 'Invalid cursor');
            }
            $query->where('id', '<', (int) $cursor);
        }
        $query->orderByDesc('id')->limit(51);
        $items = [];
        $next = null;
        $last = null;
        foreach ($query->get() as $row) {
            if (count($items) === 50) {
                $next = $last;
                break;
            }
            $items[] = $row->describe();
            $last = $row->getKey();
        }

        return response()->json(compact('items', 'next'));
    }

    public function download(Request $request, string $uuid, string $kind): StreamedResponse
    {
        $owner = $request->attributes->getString('aldente.owner');

        // Resolve the ID and pin the inode together. A later rename cannot change
        // the open handle, and a slow client never holds the writer lock.
        return ResultLock::run(LOCK_SH, static function () use ($owner, $uuid, $kind): StreamedResponse {
            $query = StoredResult::query();
            $query->getQuery()->useWritePdo();
            $item = $query->where('owner', $owner)->where('uuid', $uuid)->firstOrFail();
            $path = $item->file($kind === 'workflow');
            if ($path === null) {
                abort(404);
            }
            $stream = fopen($path, 'rb');
            if (! $stream) {
                throw new ResultStorageException('Cannot open result');
            }
            $stat = fstat($stream);
            if (! $stat) {
                fclose($stream);
                throw new ResultStorageException('Cannot read result size');
            }

            return response()->streamDownload(static function () use ($stream, $stat): void {
                try {
                    if (fpassthru($stream) !== $stat['size']) {
                        throw new ResultStorageException('Cannot stream result');
                    }
                } finally {
                    fclose($stream);
                }
            }, basename($path), [
                'Content-Length' => (string) $stat['size'],
                'Content-Type' => mime_content_type($path) ?: 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        });
    }
}
