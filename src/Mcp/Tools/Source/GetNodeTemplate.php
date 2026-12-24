<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp\Tools\Source;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Werft\Laravel\Mcp\Ability;
use Werft\Laravel\Mcp\Arguments;
use Werft\Laravel\Mcp\WerftTool;
use Werft\Laravel\Workspace\Identity;

final class GetNodeTemplate extends WerftTool
{
    protected string $name = 'get_node_template';

    protected string $description = 'Generate editable PHP from the Artisan stub. No file is created.';

    protected array $abilities = [Ability::Source];

    public function schema(JsonSchema $s): array
    {
        return ['name' => $s->string()->pattern('^[A-Z][A-Za-z0-9]{0,55}$')->required()];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return ['name' => $s->string()->pattern('^[A-Z][A-Za-z0-9]{0,55}$')->required(), 'source' => $s->string()->min(1)->required()];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        $name = $args->string('name');
        $stub = File::get(__DIR__.'/../../../../resources/node.stub');
        $source = strtr($stub, ['{{ namespace }}' => 'Werft\Nodes', '{{ class }}' => $name, '{{ id }}' => Str::snake($name)]);

        return compact('name', 'source');
    }
}
