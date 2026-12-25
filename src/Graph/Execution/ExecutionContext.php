<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Execution;

use Maduser\Aldente\Graph\Exceptions\InvalidContextAccess;
use Maduser\Aldente\Graph\ExecutionContextInterface;
use Maduser\Aldente\Graph\Route;

final readonly class ExecutionContext implements ExecutionContextInterface
{
    /**
     * @param  array<string,string|int|float|bool|object>  $values  Resolved, validated values for this invocation.
     * @param  list<Route>  $routes
     * @param  list<string>  $connected
     */
    public function __construct(
        private string $id,
        private array $values,
        private array $connected,
        private array $routes = [],
        private ?Iteration $iteration = null,
        private ?RunScope $scope = null,
    ) {}

    public function checkpoint(): void
    {
        $this->scope?->check();
    }

    public function composition(string $reference): Composition
    {
        return $this->scope?->composition($reference) ?? throw new InvalidContextAccess($this->id, $reference, 'No active workflow.');
    }

    public function iteration(): ?Iteration
    {
        return $this->iteration;
    }

    public function routes(): array
    {
        return $this->routes;
    }

    public function nodeId(): string
    {
        return $this->id;
    }

    public function isConnected(string $name): bool
    {
        if (in_array($name, $this->connected, true)) {
            return true;
        }
        $this->get($name);

        return false;
    }

    public function getString(string $name): string
    {
        $value = $this->get($name);

        return is_string($value) ? $value : throw $this->wrongType($name, 'string', $value);
    }

    public function getInt(string $name): int
    {
        $value = $this->get($name);

        return is_int($value) ? $value : throw $this->wrongType($name, 'int', $value);
    }

    public function getFloat(string $name): float
    {
        $value = $this->get($name);

        return is_float($value) ? $value : throw $this->wrongType($name, 'float', $value);
    }

    public function getBool(string $name): bool
    {
        $value = $this->get($name);

        return is_bool($value) ? $value : throw $this->wrongType($name, 'bool', $value);
    }

    public function getObject(string $name, string $type): object
    {
        $value = $this->get($name);
        if (! $value instanceof $type) {
            throw $this->wrongType($name, $type, $value);
        }

        return $value;
    }

    private function wrongType(string $name, string $type, mixed $value): InvalidContextAccess
    {
        return new InvalidContextAccess($this->id, $name, "Expected $type, got ".get_debug_type($value));
    }

    public function values(): array
    {
        return $this->values;
    }

    public function get(string $name): string|int|float|bool|object
    {
        return $this->values[$name] ?? throw new InvalidContextAccess($this->id, $name, 'Unknown field');
    }
}
