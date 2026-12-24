<?php

declare(strict_types=1);

namespace Maduser\Aldente\Graph;

use Maduser\Aldente\Graph\Validation\Signal;

abstract readonly class Port
{
    public string $label;

    public string $type;

    public function __construct(public string $name, string|TypeVariable $type, ?string $label = null)
    {
        $this->label = $label ?? ucfirst($name);
        Signal::checkName($name, $this->label);
        if (is_string($type)) {
            Signal::checkType($type);
        }
        $this->type = is_string($type) ? $type : $type->value;
    }

    /** @return array<string,mixed> */
    public function spec(): array
    {
        return ['id' => $this->name, 'label' => $this->label, 'signal' => $this->type];
    }
}
