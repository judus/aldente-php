<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp\Tools\Results;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Werft\Laravel\Mcp\Arguments;
use Werft\Laravel\Mcp\WerftTool;
use Werft\Laravel\Results\ResultLock;
use Werft\Laravel\Results\StoredResult;
use Werft\Laravel\Workspace\Identity;

final class ListResults extends WerftTool
{
    protected string $name = 'list_results';

    protected string $description = 'Browse stored files newest first, optionally by run. Pages of 25.';

    public function schema(JsonSchema $s): array
    {
        return ['run' => $s->string()->format('uuid'), 'offset' => $s->integer()->min(0)->max(2147483647)];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['items' => $s->array()->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        return ResultLock::run(LOCK_SH, static function () use ($actor, $args) {
            $query = StoredResult::query()->where('owner', $actor->owner);
            $query->getQuery()->useWritePdo();
            if ($args->has('run')) {
                $query->where('run', $args->string('run'));
            }

            $query->orderByDesc('id')->offset($args->number('offset'))->limit(25);

            return ['items' => $query->get()->map(fn (StoredResult $r) => ['run' => $r->run] + $r->describe())->all()];
        });
    }
}
