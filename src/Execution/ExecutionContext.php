<?php

declare(strict_types=1);

namespace Werft\Graph\Execution;

use LogicException;
use Werft\Graph\ExecutionContextInterface;

final readonly class ExecutionContext implements ExecutionContextInterface
{
    /**
     * @param  array<string,mixed>  $values  Resolved, validated values for this invocation.
     * @param  list<string>  $connected
     */
    public function __construct(
        private string $id,
        private array $values,
        private array $connected,
    ) {}

    public function nodeId(): string
    {
        return $this->id;
    }

    public function isConnected(string $name): bool
    {
        $this->value($name);

        return in_array($name, $this->connected, true);
    }

    public function getString(string $name): string
    {
        return $this->scalar($name, 'string');
    }

    public function getInt(string $name): int
    {
        return $this->scalar($name, 'int');
    }

    public function getFloat(string $name): float
    {
        return $this->scalar($name, 'float');
    }

    public function getBool(string $name): bool
    {
        return $this->scalar($name, 'bool');
    }

    public function getObject(string $name, string $type): object
    {
        $value = $this->value($name);
        if (! $value instanceof $type) {
            throw new LogicException("Expected $type at $this->id / $name, got ".get_debug_type($value));
        }

        return $value;
    }

    private function scalar(string $name, string $type): mixed
    {
        $value = $this->value($name);
        if (get_debug_type($value) !== $type) {
            throw new LogicException("Expected $type at $this->id / $name, got ".get_debug_type($value));
        }

        return $value;
    }

    private function value(string $name): mixed
    {
        return $this->values[$name] ?? throw new LogicException("Unknown field $this->id / $name");
    }
}
