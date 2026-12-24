<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Results;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\AgentException;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Results\ResultLock;
use Maduser\Aldente\Laravel\Results\StoredResult;
use Maduser\Aldente\Laravel\Workspace\Identity;

final class ReadResult extends AldenteTool
{
    protected string $name = 'read_result';

    protected string $description = 'Read up to 12288 bytes of a file or workflow sidecar. Offset is in bytes.';

    public function schema(JsonSchema $s): array
    {
        return [
            'id' => $s->string()->format('uuid')->required(),
            'offset' => $s->integer()->min(0)->max(2147483647),
            'kind' => $s->string()->enum(['file', 'workflow']),
        ];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return [
            'base64' => $s->string()->required(),
            'bytes' => $s->integer()->min(0)->max(2147483647)->required(),
            'next' => $s->integer()->nullable()->required(),
        ];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        return ResultLock::run(LOCK_SH, static function () use ($actor, $args) {
            $query = StoredResult::query();
            $query->getQuery()->useWritePdo();
            $item = $query->where('owner', $actor->owner)->where('uuid', $args->string('id'))->firstOrFail();
            $path = $item->file($args->optional('kind') === 'workflow') ?? abort(404);
            $offset = $args->number('offset');
            $size = filesize($path);
            if ($size === false) {
                throw new \RuntimeException('Result stat failed.');
            }
            if ($offset > $size) {
                throw new AgentException(
                    'INVALID_OFFSET',
                    'Offset exceeds the file length.',
                    'Start at zero and follow next until null.',
                    'tools.read_result',
                );
            }
            $data = file_get_contents($path, false, null, $offset, 12288);
            if ($data === false) {
                throw new \RuntimeException('Result read failed.');
            }
            $end = $offset + strlen($data);

            return ['base64' => base64_encode($data), 'bytes' => $size, 'next' => $end < $size ? $end : null];
        });
    }
}
