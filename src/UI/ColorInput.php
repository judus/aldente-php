<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

final readonly class ColorInput extends Control
{
    public function __construct(string $name, string $default, ?string $label = null, bool $connectable = false)
    {
        parent::__construct($name, 'string', $default, $label, $connectable);
    }

    protected function allows(mixed $value): bool
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/D', $value) === 1;
    }

    protected function widget(): array
    {
        return ['kind' => 'color'];
    }
}
