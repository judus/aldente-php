<?php

declare(strict_types=1);

namespace Werft\Graph;

final readonly class NodeResult implements NodeResultInterface
{
    /** @param array<string,mixed> $values
     * @param array<string,string> $previews */
    private function __construct(private array $values, private array $previews) {}

    /** @param array<string,mixed> $values
     * @param array<string,string> $previews */
    public static function create(array $values, array $previews = []): self
    {
        return new self($values, $previews);
    }

    public function values(): array
    {
        return $this->values;
    }

    public function previews(): array
    {
        return $this->previews;
    }
}
