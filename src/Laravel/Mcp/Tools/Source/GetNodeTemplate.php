<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Source;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Maduser\Aldente\Laravel\Mcp\Ability;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Workspace\Identity;

final class GetNodeTemplate extends AldenteTool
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
        $stub = File::get(__DIR__.'/../../../../../resources/node.stub');
        $source = strtr($stub, ['{{ namespace }}' => 'Maduser\Aldente\Nodes', '{{ class }}' => $name, '{{ id }}' => Str::snake($name)]);

        return compact('name', 'source');
    }
}
