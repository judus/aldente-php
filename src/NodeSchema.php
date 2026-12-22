<?php

declare(strict_types=1);

namespace Werft\Graph;

final readonly class NodeSchema implements NodeSchemaInterface
{
    /** @param list<Input> $inputs
     * @param list<UI\Element> $controls
     * @param list<Output> $outputs */
    private function __construct(private string $type, private string $name, private string $category, private array $inputs, private array $controls, private array $outputs) {}

    /** @param list<Input> $inputs
     * @param list<UI\Element> $controls
     * @param list<Output> $outputs */
    public static function create(string $id, string $name, string $category, array $inputs = [], array $controls = [], array $outputs = [], int $version = 1): self
    {
        return new self($id.'_v'.$version, $name, $category, $inputs, $controls, $outputs);
    }

    public function type(): string
    {
        return $this->type;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function category(): string
    {
        return $this->category;
    }

    public function inputs(): array
    {
        return $this->inputs;
    }

    public function controls(): array
    {
        return $this->controls;
    }

    public function outputs(): array
    {
        return $this->outputs;
    }
}
