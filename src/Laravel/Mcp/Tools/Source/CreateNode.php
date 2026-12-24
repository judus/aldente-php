<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Source;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\Ability;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Source\NodeSource;
use Maduser\Aldente\Laravel\Source\SourceStore;
use Maduser\Aldente\Laravel\Workspace\Identity;

final class CreateNode extends AldenteTool
{
    protected string $name = 'create_node';

    protected string $description = 'Install a new trusted PHP class and register it in Studio.';

    protected array $abilities = [Ability::Source];

    protected bool $readOnly = false;

    protected bool $destructive = true;

    public function schema(JsonSchema $s): array
    {
        return [
            'name' => $s->string()->pattern('^[A-Z][A-Za-z0-9]{0,55}$')->required(),
            'source' => $s->string()->min(1)->max(65536)->required(),
        ];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return [
            'type' => $s->string()->min(1)->required(),
            'name' => $s->string()->pattern('^[A-Z][A-Za-z0-9]{0,55}$')->required(),
            'revision' => $s->string()->pattern('^[a-f0-9]{64}$')->required(),
        ];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $file = new NodeSource($args->string('name'), $args->string('source'));
        $saved = app(SourceStore::class)->save($file, null);

        return ['type' => $saved['type'], 'revision' => $file->revision(), 'name' => $file->name];
    }
}
