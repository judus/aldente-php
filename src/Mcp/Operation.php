<?php

declare(strict_types=1);

namespace Werft\Laravel\Mcp;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\JsonSchema as Factory;
use Illuminate\Support\Facades\Gate;
use Werft\Laravel\Source\SourceStore;
use Werft\Laravel\Workspace\Identity;

abstract class Operation
{
    protected string $name;

    protected string $description;

    /** @var list<string> */
    protected array $abilities = [];

    public function name(): string
    {
        return $this->name;
    }

    public function description(): string
    {
        return $this->description;
    }

    final public function available(): bool
    {
        foreach ($this->abilities as $ability) {
            if (! Gate::allows($ability)) {
                return false;
            }
            if ($ability === 'werft.mcpSource' && ! app(SourceStore::class)->canEdit()) {
                return false;
            }
        }

        return true;
    }

    /** @return array<string,mixed> */
    abstract public function inputs(JsonSchema $schema): array;

    /** @return array<string,mixed> */
    abstract public function outputs(JsonSchema $schema): array;

    /** @return array<string,mixed> */
    final public function inputSchema(): array
    {
        return Factory::object($this->inputs(...))->toArray() + ['additionalProperties' => false];
    }

    /** @return array<string,mixed> */
    final public function outputSchema(): array
    {
        return Factory::object($this->outputs(...))->toArray();
    }

    /** @return array<string,mixed> */
    abstract public function execute(Arguments $args, Identity $actor): array;
}
