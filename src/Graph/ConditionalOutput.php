<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

/** Named groups must publish exactly one value. Ungrouped outputs may be omitted independently. */
final readonly class ConditionalOutput extends Output
{
    public function __construct(string $name, string|TypeVariable $type, ?string $label = null, public ?string $group = null)
    {
        parent::__construct($name, $type, $label);
        if ($group !== null && trim($group) === '') {
            throw new Exceptions\InvalidNodeSchema('Expected a conditional group name');
        }
    }

    public function spec(): array
    {
        return parent::spec() + ['conditional' => true, 'group' => $this->group];
    }
}
