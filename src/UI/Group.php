<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

use Maduser\Aldente\Graph\Exceptions\InvalidNodeSchema;

final readonly class Group extends Container
{
    /** @param list<Element> $children */
    public function __construct(private string $label, array $children, private bool $collapsed = false)
    {
        if (trim($label) === '') {
            throw new InvalidNodeSchema('A group needs a label');
        }
        parent::__construct($children);
    }

    public function layout(): array
    {
        return ['kind' => 'group', 'label' => $this->label, 'collapsed' => $this->collapsed, 'children' => $this->children()];
    }
}
