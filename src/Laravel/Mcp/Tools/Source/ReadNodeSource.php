<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Source;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\Ability;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Source\SourceStore;
use Maduser\Aldente\Laravel\Workspace\Identity;

final class ReadNodeSource extends AldenteTool
{
    protected string $name = 'read_node_source';

    protected string $description = 'Read the complete PHP file and its SHA-256 revision by class name.';

    protected array $abilities = [Ability::Source];

    public function schema(JsonSchema $s): array
    {
        return ['name' => $s->string()->pattern('^[A-Z][A-Za-z0-9]{0,55}$')->required()];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return [
            'name' => $s->string()->pattern('^[A-Z][A-Za-z0-9]{0,55}$')->required(),
            'source' => $s->string()->min(1)->required(),
            'revision' => $s->string()->pattern('^[a-f0-9]{64}$')->required(),
        ];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        return app(SourceStore::class)->read($args->string('name'))->document();
    }
}
