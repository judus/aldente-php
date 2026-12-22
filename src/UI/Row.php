<?php

declare(strict_types=1);

namespace Werft\Graph\UI;

readonly class Row implements Element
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
            throw new \LogicException('Expected a non-empty list of UI elements');
        }
        foreach ($children as $child) {
            if (! $child instanceof Element) {
                throw new \LogicException('Invalid layout child');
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

    public function layout(): array
    {
        return ['kind' => 'row', 'children' => $this->children()];
    }
}
