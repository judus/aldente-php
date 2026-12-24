<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

/** Ordered values. The port contract defines and validates the element type. */
final readonly class ValueList
{
    /** @var list<string|int|float|bool|object> */
    public array $items;

    /** @param array<array-key,string|int|float|bool|object> $items */
    public function __construct(array $items)
    {
        if (! array_is_list($items)) {
            throw new Exceptions\InvalidGraph('Collection items must be a list');
        }
        $this->items = $items;
    }
}
