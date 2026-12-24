<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

final readonly class Toggle extends Control
{
    public function __construct(string $name, bool $default, ?string $label = null, bool $connectable = false)
    {
        parent::__construct($name, 'bool', $default, $label, $connectable);
    }

    protected function widget(): array
    {
        return ['kind' => 'toggle'];
    }
}
