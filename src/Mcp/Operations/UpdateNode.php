<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp\Operations;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Werft\Laravel\Mcp\Ability;
use Werft\Laravel\Mcp\Arguments;
use Werft\Laravel\Mcp\Operation;
use Werft\Laravel\Source\NodeSource;
use Werft\Laravel\Source\SourceStore;
use Werft\Laravel\Workspace\Identity;

final class UpdateNode extends Operation
{
    protected string $name = 'update_node';

    protected string $description = 'Replace a matching PHP revision, retaining the type ID.';

    protected array $abilities = [Ability::Source];

    public function inputs(JsonSchema $s): array
    {
        return [
            'name' => $s->string()->pattern('^[A-Z][A-Za-z0-9]{0,55}$')->required(),
            'source' => $s->string()->min(1)->max(65536)->required(),
            'revision' => $s->string()->pattern('^[a-f0-9]{64}$')->required(),
        ];
    }

    public function outputs(JsonSchema $s): array
    {
        return [
            'type' => $s->string()->min(1)->required(),
            'name' => $s->string()->pattern('^[A-Z][A-Za-z0-9]{0,55}$')->required(),
            'revision' => $s->string()->pattern('^[a-f0-9]{64}$')->required(),
        ];
    }

    public function execute(Arguments $args, Identity $actor): array
    {
        $file = new NodeSource($args->string('name'), $args->string('source'));
        $saved = app(SourceStore::class)->save($file, $args->string('revision'));

        return ['type' => $saved['type'], 'revision' => $file->revision(), 'name' => $file->name];
    }
}
