<?php

declare(strict_types=1);

namespace Werft\Graph\Catalog;

final class Registry
{
    /** @var array<string,Operation> */
    private array $operations = [];

    /** @param list<class-string> $classes */
    public function __construct(array $classes)
    {
        foreach ($classes as $class) {
            $this->register(Operation::describe($class));
        }
    }

    public function register(Operation $op): void
    {
        $id = $op->schema->type;
        if (isset($this->operations[$id])) {
            throw new \LogicException("Duplicate node $id");
        }
        $this->operations[$id] = $op;
    }

    public function get(string $type): ?Operation
    {
        return $this->operations[$type] ?? null;
    }

    /** @return array<string,array<string,mixed>> */
    public function catalog(): array
    {
        return array_map(fn (Operation $op) => $op->schema->spec(), $this->operations);
    }
}
