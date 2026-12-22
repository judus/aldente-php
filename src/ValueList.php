<?php

declare(strict_types=1);

namespace Werft\Graph;

/** Ordered collection of the active inputs to Collect. */
final readonly class ValueList
{
    /** @param list<string|int|float|bool|object> $items */
    public function __construct(public array $items) {}
}
