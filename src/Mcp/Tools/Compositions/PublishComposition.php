<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp\Tools\Compositions;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Werft\Laravel\Mcp\Ability;
use Werft\Laravel\Mcp\Arguments;
use Werft\Laravel\Mcp\WerftTool;
use Werft\Laravel\Workspace\CompositionLibrary;
use Werft\Laravel\Workspace\Identity;

final class PublishComposition extends WerftTool
{
    protected string $name = 'publish_composition';

    protected string $description = 'Publish a saved local definition. Pass an existing family to append a version.';

    protected array $abilities = [Ability::Write];

    protected bool $readOnly = false;

    public function schema(JsonSchema $s): array
    {
        return [
            'id' => $s->string()->format('uuid')->required(),
            'revision' => $s->string()->format('uuid')->required(),
            'definition' => $s->string()->min(1)->required(),
            'family' => $s->string()->format('uuid'),
            'category' => $s->string()->min(1)->required(),
            'description' => $s->string()->max(500),
        ];
    }

    public function outputSchema(JsonSchema $s): array
    {
        return [
            'revision' => $s->string()->format('uuid')->required(),
            'entry' => $s->string()->format('uuid')->required(),
            'version' => $s->integer()->min(0)->max(2147483647)->required(),
            'family' => $s->string()->format('uuid')->required(),
        ];
    }

    protected function execute(Arguments $args, Identity $actor): array
    {
        return app(CompositionLibrary::class)->publish(
            $actor->owner,
            $args->string('revision'),
            $args->string('id'),
            $args->string('definition'),
            $args->optional('family'),
            trim($args->string('category')),
            trim($args->optional('description') ?? ''),
        );
    }
}
