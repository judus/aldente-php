<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp\Operations;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Werft\Graph\Catalog\Registry;
use Werft\Laravel\Execution\NodeTest;
use Werft\Laravel\Execution\RunQueue;
use Werft\Laravel\Mcp\Ability;
use Werft\Laravel\Mcp\AgentException;
use Werft\Laravel\Mcp\Arguments;
use Werft\Laravel\Mcp\Operation;
use Werft\Laravel\Source\SourceStore;
use Werft\Laravel\Workspace\Identity;

final class TestNode extends Operation
{
    protected string $name = 'test_node';

    protected string $description = 'Queue a real single-node run. Scalar inputs only. Side effects are possible.';

    protected array $abilities = [Ability::Source, Ability::Run];

    public function inputs(JsonSchema $s): array
    {
        return ['type' => $s->string()->min(1)->required(), 'inputs' => $s->object()];
    }

    public function outputs(JsonSchema $s): array
    {
        return ['run' => $s->string()->format('uuid')->required()];
    }

    public function execute(Arguments $args, Identity $actor): array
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
