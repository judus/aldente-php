<?php

declare(strict_types=1);

namespace Werft\Graph\UI;

use Werft\Graph\Exceptions\InvalidNodeSchema;
use Werft\Graph\Validation\TextLength;

final readonly class TextInput extends Control
{
    public const MAX_LENGTH = 65536;

    public function __construct(string $name, string $default, ?string $label = null, bool $connectable = false, public int $maxLength = 120)
    {
        if ($maxLength < 1 || $maxLength > self::MAX_LENGTH) {
            throw new InvalidNodeSchema("Invalid text length for $name");
        }
        parent::__construct($name, 'string', $default, $label, $connectable);
    }

    protected function allows(mixed $value): bool
    {
        return is_string($value) && TextLength::utf16($value) <= $this->maxLength;
    }

    protected function widget(): array
    {
        return ['kind' => 'text', 'maxLength' => $this->maxLength];
    }
}
