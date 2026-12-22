<?php

declare(strict_types=1);

namespace Werft\Graph\Execution;

use Werft\Graph\Exceptions\InvalidContextAccess;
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
        $value = $this->value($name);

        return is_string($value) ? $value : throw $this->wrongType($name, 'string', $value);
    }

    public function getInt(string $name): int
    {
        $value = $this->value($name);

        return is_int($value) ? $value : throw $this->wrongType($name, 'int', $value);
    }

    public function getFloat(string $name): float
    {
        $value = $this->value($name);

        return is_float($value) ? $value : throw $this->wrongType($name, 'float', $value);
    }

    public function getBool(string $name): bool
    {
        $value = $this->value($name);

        return is_bool($value) ? $value : throw $this->wrongType($name, 'bool', $value);
    }

    public function getObject(string $name, string $type): object
    {
        $value = $this->value($name);
        if (! $value instanceof $type) {
            throw $this->wrongType($name, $type, $value);
        }

        return $value;
    }

    private function wrongType(string $name, string $type, mixed $value): InvalidContextAccess
    {
        return new InvalidContextAccess($this->id, $name, "Expected $type, got ".get_debug_type($value));
    }

    private function value(string $name): mixed
    {
        return $this->values[$name] ?? throw new InvalidContextAccess($this->id, $name, 'Unknown field');
    }
}
