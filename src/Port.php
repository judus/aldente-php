<?php

declare(strict_types=1);

namespace Werft\Graph;

use Werft\Graph\Validation\Signal;

abstract readonly class Port
{
    public string $label;

    public function __construct(public string $name, public string $type, ?string $label = null)
    {
        $this->label = $label ?? ucfirst($name);
        Signal::checkName($name, $this->label);
        Signal::checkType($type);
    }

    /** @return array<string,mixed> */
    public function spec(): array
    {
        return ['id' => $this->name, 'label' => $this->label, 'signal' => $this->type];
    }
}
