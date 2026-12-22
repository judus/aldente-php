<?php

declare(strict_types=1);

namespace Werft\Graph;

final readonly class ExecutionContext implements ExecutionContextInterface
{
    /** @param array<string,bool> $connections */
    public function __construct(private string $id, private array $connections) {}

    public function nodeId(): string
    {
        return $this->id;
    }

    public function isConnected(string $input): bool
    {
        return $this->connections[$input] ?? throw new \LogicException("Unknown input $input");
    }
}
