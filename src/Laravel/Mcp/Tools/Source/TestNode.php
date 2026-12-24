<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Source;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Maduser\Aldente\Graph\Catalog\Registry;
use Maduser\Aldente\Laravel\Execution\NodeTest;
use Maduser\Aldente\Laravel\Execution\RunQueue;
use Maduser\Aldente\Laravel\Mcp\Ability;
use Maduser\Aldente\Laravel\Mcp\AgentException;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Source\SourceStore;
use Maduser\Aldente\Laravel\Workspace\Identity;

final class TestNode extends AldenteTool
{
    protected string $name = 'test_node';

    protected string $description = 'Queue a real single-node run. Scalar inputs only. Side effects are possible.';

    protected array $abilities = [Ability::Source, Ability::Run];

    protected bool $readOnly = false;

    protected bool $destructive = true;

    public function schema(JsonSchema $s): array
    {
        return ['type' => $s->string()->min(1)->required(), 'inputs' => $s->object()];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['run' => $s->string()->format('uuid')->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $type = $args->string('type');
        $schema = app(Registry::class)->get($type)?->schema;
        if (! $schema || ! isset(app(SourceStore::class)->sourceNames()[$type])) {
            throw new AgentException(
                'NO_CUSTOM_NODE',
                'A saved PHP node is required.',
                'Use describe_node to check its type and source.',
                'nodes.lifecycle',
            );
        }
        $doc = NodeTest::document($schema);
        $ids = app(RunQueue::class)->submit(
            $actor->owner,
            $actor->actor,
            (string) Str::uuid(),
            'Test '.$type,
            $doc,
            $args->object('inputs'),
            new \stdClass,
            1,
            false,
        );

        return ['run' => $ids[0]];
    }
}
