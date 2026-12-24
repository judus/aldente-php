<?php

declare(strict_types=1);

namespace Maduser\Aldente\UI;

use Maduser\Aldente\Graph\Exceptions\InvalidNodeSchema;
use Maduser\Aldente\Graph\Validation\TextLength;

final readonly class Dropdown extends Control
{
    /** @param array<string,string> $options */
    public function __construct(string $name, private array $options, string $default, ?string $label = null, bool $connectable = false)
    {
        foreach ($options as $key => $title) {
            if (! self::validOption($key, $title)) {
                throw new InvalidNodeSchema('Use string keys and labels for options');
            }
        }
        parent::__construct($name, 'string', $default, $label, $connectable);
    }

    private static function validOption(mixed $key, mixed $label): bool
    {
        return is_string($key) && $key !== '' && TextLength::utf16($key) <= 120 && is_string($label) && trim($label) !== '';
    }

    protected function allows(mixed $value): bool
    {
        return is_string($value) && isset($this->options[$value]);
    }

    protected function widget(): array
    {
        $items = [];
        foreach ($this->options as $value => $label) {
            $items[] = compact('value', 'label');
        }

        return ['kind' => 'dropdown', 'options' => $items];
    }
}
