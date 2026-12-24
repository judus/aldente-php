<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Source;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\Ability;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Source\NodeUsage;
use Maduser\Aldente\Laravel\Source\SourceStore;
use Maduser\Aldente\Laravel\Workspace\Identity;

final class DeleteNode extends AldenteTool
{
    protected string $name = 'delete_node';

    protected string $description = 'Remove an unused PHP class after checking every workspace and active run.';

    protected array $abilities = [Ability::Source, Ability::Delete];

    protected bool $readOnly = false;

    protected bool $destructive = true;

    public function schema(JsonSchema $s): array
    {
        return [
            'name' => $s->string()->pattern('^[A-Z][A-Za-z0-9]{0,55}$')->required(),
            'revision' => $s->string()->pattern('^[a-f0-9]{64}$')->required(),
        ];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['deleted' => $s->string()->min(1)->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $name = $args->string('name');
        app(SourceStore::class)->delete($name, $args->string('revision'), app(NodeUsage::class));

        return ['deleted' => $name];
    }
}
