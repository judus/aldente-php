<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Documentation;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Mcp\Handbook;
use Maduser\Aldente\Laravel\Workspace\Identity;

final class Discover extends AldenteTool
{
    protected string $name = 'discover';

    protected string $description = 'Find permitted tools and documentation. Filter by keyword to keep the response small.';

    public function schema(JsonSchema $schema): array
    {
        return ['filter' => $schema->string()->min(1)->max(100)];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        return app(Handbook::class)->index($args->optional('filter') ?? '');
    }
}
