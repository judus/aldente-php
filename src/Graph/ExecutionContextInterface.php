<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

interface ExecutionContextInterface
{
    /** @return list<Route> */
    public function routes(): array;

    /** Check for cancellation between long operations inside a node. */
    public function checkpoint(): void;

    public function composition(string $reference): Execution\Composition;

    public function iteration(): ?Execution\Iteration;

    public function nodeId(): string;

    public function isConnected(string $name): bool;

    public function get(string $name): string|int|float|bool|object;

    /** @return array<string,string|int|float|bool|object> */
    public function values(): array;

    public function getString(string $name): string;

    public function getInt(string $name): int;

    public function getFloat(string $name): float;

    public function getBool(string $name): bool;

    /**
     * @template T of object
     *
     * @param  class-string<T>  $type
     * @return T
     */
    public function getObject(string $name, string $type): object;
}
