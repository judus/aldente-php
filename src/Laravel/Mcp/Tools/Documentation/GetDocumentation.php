<?php

declare(strict_types=1);

namespace Maduser\Aldente\Laravel\Mcp\Tools\Documentation;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Maduser\Aldente\Laravel\Mcp\AldenteTool;
use Maduser\Aldente\Laravel\Mcp\Arguments;
use Maduser\Aldente\Laravel\Mcp\Handbook;
use Maduser\Aldente\Laravel\Workspace\Identity;

final class GetDocumentation extends AldenteTool
{
    protected string $name = 'get_documentation';

    protected string $description = 'Read a focused topic or tools.<name> for the exact schema and usage example. Defaults to overview.';

    public function schema(JsonSchema $schema): array
    {
        return ['topic' => $schema->string()->min(1)->max(100)];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        return app(Handbook::class)->read($args->optional('topic') ?? 'overview');
    }
}
