<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp\Operations;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Werft\Laravel\Mcp\Ability;
use Werft\Laravel\Mcp\Arguments;
use Werft\Laravel\Mcp\Operation;
use Werft\Laravel\Source\SourceStore;
use Werft\Laravel\Workspace\Identity;

final class ReadNodeSource extends Operation
{
    protected string $name = 'read_node_source';

    protected string $description = 'Read the complete PHP file and its SHA-256 revision by class name.';

    protected array $abilities = [Ability::Source];

    public function inputs(JsonSchema $s): array
    {
        return ['name' => $s->string()->pattern('^[A-Z][A-Za-z0-9]{0,55}$')->required()];
    }

    public function outputs(JsonSchema $s): array
    {
        return [
            'name' => $s->string()->pattern('^[A-Z][A-Za-z0-9]{0,55}$')->required(),
            'source' => $s->string()->min(1)->required(),
            'revision' => $s->string()->pattern('^[a-f0-9]{64}$')->required(),
        ];
    }

    public function execute(Arguments $args, Identity $actor): array
    {
        return app(SourceStore::class)->read($args->string('name'))->document();
    }
}
