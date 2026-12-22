<?php

declare(strict_types=1);

namespace Werft\Graph\Catalog;

use Werft\Graph\Exceptions\InvalidRegistration;
use Werft\Graph\NodeInterface;
use Werft\Graph\NodeSchema;

/** A registered executable class and its validated contract. */
final readonly class Operation
{
    /** @param class-string<NodeInterface> $class */
    private function __construct(public string $class, public NodeSchema $schema) {}

    /** @param class-string $class */
    public static function describe(string $class): self
    {
        if (! is_subclass_of($class, NodeInterface::class) || ! (new \ReflectionClass($class))->isInstantiable()) {
            throw new InvalidRegistration("$class must be a concrete Werft node");
        }

        return new self($class, $class::getSchema());
    }
}
