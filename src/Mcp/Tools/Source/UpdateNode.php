<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp\Tools\Source;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Werft\Laravel\Mcp\Ability;
use Werft\Laravel\Mcp\Arguments;
use Werft\Laravel\Mcp\WerftTool;
use Werft\Laravel\Source\NodeSource;
use Werft\Laravel\Source\SourceStore;
use Werft\Laravel\Workspace\Identity;

final class UpdateNode extends WerftTool
{
    protected string $name = 'update_node';

    protected string $description = 'Replace a matching PHP revision, retaining the type ID.';

    protected array $abilities = [Ability::Source];

    protected bool $readOnly = false;

    protected bool $destructive = true;

    public function schema(JsonSchema $s): array
    {
        return [
            'name' => $s->string()->pattern('^[A-Z][A-Za-z0-9]{0,55}$')->required(),
            'source' => $s->string()->min(1)->max(65536)->required(),
            'revision' => $s->string()->pattern('^[a-f0-9]{64}$')->required(),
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
        $saved = app(SourceStore::class)->save($file, $args->string('revision'));

        return ['type' => $saved['type'], 'revision' => $file->revision(), 'name' => $file->name];
    }
}
