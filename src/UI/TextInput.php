<?php

declare(strict_types=1);

namespace Werft\Graph\UI;

final readonly class TextInput extends Control
{
    public function __construct(string $name, string $default, ?string $label = null, bool $connectable = false)
    {
        parent::__construct($name, 'string', $default, $label, $connectable);
    }

    protected function widget(): array
    {
        return ['kind' => 'text'];
    }
}
