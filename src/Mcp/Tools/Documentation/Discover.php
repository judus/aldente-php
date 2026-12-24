<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp\Tools\Documentation;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Werft\Laravel\Mcp\Arguments;
use Werft\Laravel\Mcp\Handbook;
use Werft\Laravel\Mcp\WerftTool;
use Werft\Laravel\Workspace\Identity;

final class Discover extends WerftTool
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
