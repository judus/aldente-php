<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

use Maduser\Aldente\Graph\Exceptions\InvalidNodeSchema;

abstract readonly class Container implements Element
{
    /** @param list<Element> $children */
    public function __construct(private array $children)
    {
        self::checkChildren($children);
    }

    /** @param array<mixed> $children */
    private static function checkChildren(array $children): void
    {
        if (! $children || ! array_is_list($children)) {
            throw new InvalidNodeSchema('Expected a non-empty list of UI elements');
        }
        foreach ($children as $child) {
            if (! $child instanceof Element) {
                throw new InvalidNodeSchema('Invalid layout child');
            }
        }
    }

    final public function fields(): iterable
    {
        foreach ($this->children as $child) {
            yield from $child->fields();
        }
    }

    /** @return list<array<string,mixed>> */
    final protected function children(): array
    {
        return array_map(fn (Element $e) => $e->layout(), $this->children);
    }
}
