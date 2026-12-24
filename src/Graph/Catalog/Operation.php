<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph\Catalog;

use Maduser\Aldente\Graph\Exceptions\InvalidRegistration;
use Maduser\Aldente\Graph\NodeInterface;
use Maduser\Aldente\Graph\NodeSchema;

/** A registered executable class and its validated contract. */
final readonly class Operation
{
    /** @param class-string<NodeInterface> $class */
    private function __construct(public string $class, public NodeSchema $schema) {}

    /** @param class-string $class */
    public static function describe(string $class): self
    {
        if (! is_subclass_of($class, NodeInterface::class) || ! (new \ReflectionClass($class))->isInstantiable()) {
            throw new InvalidRegistration("$class must be a concrete AlDente node");
        }

        return new self($class, $class::getSchema());
    }
}
